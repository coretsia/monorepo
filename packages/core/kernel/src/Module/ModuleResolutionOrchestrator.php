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

namespace Coretsia\Kernel\Module;

use Coretsia\Contracts\Module\ManifestReaderInterface;
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Contracts\Module\ModuleManifest;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\SpanInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\BootstrapConfig;
use Coretsia\Kernel\Boot\BootstrapConfigResolver;
use Coretsia\Kernel\Boot\BootstrapInput;
use Coretsia\Kernel\Boot\BootstrapSourceSnapshot;
use Coretsia\Kernel\Boot\Exception\BootstrapException;
use Coretsia\Kernel\Module\Exception\CanonicalPresetOverrideException;
use Coretsia\Kernel\Module\Exception\InvalidModuleSelectionException;
use Coretsia\Kernel\Module\Exception\ModePresetInvalidException;
use Coretsia\Kernel\Module\Exception\ModePresetNotFoundException;
use Coretsia\Kernel\Module\Exception\ModuleConflictException;
use Coretsia\Kernel\Module\Exception\ModuleCycleDetectedException;
use Coretsia\Kernel\Module\Exception\ModuleDiscoverySourceUnsupportedException;
use Coretsia\Kernel\Module\Exception\ModuleManifestInvalidException;
use Coretsia\Kernel\Module\Exception\ModuleRequiredMissingException;
use Coretsia\Kernel\Module\Exception\ModuleResolutionException;
use Coretsia\Kernel\Module\Preset\PresetNamespaceResolver;
use Psr\Log\LoggerInterface;

/**
 * Kernel-owned module resolution entrypoint.
 *
 * This class owns canonical target-local module resolution and the
 * cross-target projection required by Console container composition.
 *
 * Both operations reuse the same installed manifest, module selection,
 * dependency-closure resolution and application-role validation.
 *
 * Only requested-target resolution owns module-resolution observability.
 *
 * Phase A preset policy and effective module selection inputs:
 *
 * - BootstrapConfig::preset();
 * - namespace-bound mode preset policy loaded through FilesystemModePresetLoader;
 * - effective application module overrides.
 *
 * Phase B installed resolution additionally reads Composer installed metadata
 * through ManifestReaderInterface after Phase A selection is resolved.
 *
 * BootstrapConfig::appTarget() selects target-local preset roots and
 * overrides for Phase A and is emitted as ModulePlan::app metadata.
 * Application-role policy belongs to ModuleSelectionFactory.
 * Dependency-graph traversal remains target-agnostic.
 *
 * Console container composition additionally resolves the effective project
 * targets against the same installed manifest. Expected non-Console
 * target-local failures do not remove project membership or establish
 * successful empty module plans.
 *
 * This orchestrator intentionally does not:
 *
 * - read config/modules.php;
 * - read apps/<app>/config/modules.php;
 * - scan apps/<app>;
 * - infer the app target from filesystem;
 * - write artifacts;
 * - emit stdout/stderr;
 * - log raw paths or raw metadata.
 *
 * Preset schema validation is performed by the loader through
 * ModePresetSchemaValidator.
 *
 * Graph policy is delegated to ModuleGraphResolver.
 *
 * @internal Kernel provider-wired orchestration service. Public consumers
 * should rely on ModulePlan output and ModuleResolutionException boundaries.
 */
final readonly class ModuleResolutionOrchestrator
{
    private const string DISCOVERY_SOURCE_COMPOSER = 'composer';
    private const string INVALID_SOURCE_PLACEHOLDER = 'invalid';
    private const string SPAN_MODULES_RESOLVE = 'kernel.modules_resolve';
    private const string OPERATION_RESOLVE = 'resolve';
    private const string OUTCOME_SUCCESS = 'success';
    private const string OUTCOME_UNEXPECTED_FAILURE = 'unexpected_failure';

    private string $discoverySource;

    /**
     * @var list<string>
     */
    private array $allowedDiscoverySources;

    /**
     * @param array<string, mixed> $modulesConfig The `kernel.modules` config subtree.
     */
    public function __construct(
        private ModePresetLoaderFactory $presetLoaderFactory,
        private PresetNamespaceResolver $presetNamespaceResolver,
        private ModuleSelectionFactory $moduleSelectionFactory,
        private ManifestReaderInterface $manifestReader,
        private ModulePlanResolver $modulePlanResolver,
        private TracerPortInterface $tracer,
        private MeterPortInterface $meter,
        private Stopwatch $stopwatch,
        private LoggerInterface $logger,
        array $modulesConfig,
    ) {
        $this->discoverySource = self::readDiscoverySource($modulesConfig);
        $this->allowedDiscoverySources = self::readAllowedDiscoverySources($modulesConfig);
    }

    /**
     * Resolves one explicit target using either the supplied installed
     * manifest or canonical installed metadata discovery.
     */
    public function resolve(
        BootstrapConfig $bootstrapConfig,
        ?ModuleManifest $manifest = null,
    ): ModuleResolution {
        $span = $this->safeStartSpan();
        $startedAt = $this->safeStartTimer();

        try {
            $resolution = $this->resolveTargetLocal(
                bootstrapConfig: $bootstrapConfig,
                manifest: $manifest,
            );

            $this->emitResolutionObservabilityForStartedAt(
                span: $span,
                startedAt: $startedAt,
                outcome: self::OUTCOME_SUCCESS,
            );

            return $resolution;
        } catch (ModuleResolutionException $exception) {
            $outcome = self::outcomeForException($exception);

            $this->logResolutionFailure(
                $exception,
                $bootstrapConfig,
            );

            $this->emitResolutionObservabilityForStartedAt(
                span: $span,
                startedAt: $startedAt,
                outcome: $outcome,
            );

            throw $exception;
        } catch (\Throwable $exception) {
            $this->emitResolutionObservabilityForStartedAt(
                span: $span,
                startedAt: $startedAt,
                outcome: self::OUTCOME_UNEXPECTED_FAILURE,
            );

            throw $exception;
        }
    }

    /**
     * Resolves the canonical module inputs for container composition.
     *
     * Non-Console composition remains target-local. Console composition
     * reuses the requested target's resolution and independently resolves
     * the remaining project targets against the same installed manifest.
     *
     * @param array<string, mixed> $kernelConfig The kernel config subtree.
     */
    public function resolveForContainerComposition(
        BootstrapConfig $bootstrapConfig,
        BootstrapSourceSnapshot $snapshot,
        BootstrapConfigResolver $bootstrapConfigResolver,
        array $kernelConfig,
    ): ModuleResolution {
        if ($bootstrapConfig->appTarget() !== AppTarget::Console) {
            return $this->resolve($bootstrapConfig);
        }

        $snapshot->assertApplicationRoot($bootstrapConfig->applicationRoot());

        if ($bootstrapConfig->appEnv() !== $snapshot->appEnv()) {
            throw BootstrapException::withReason(
                BootstrapException::REASON_OVERRIDES_INVALID,
            );
        }

        if ($bootstrapConfig->envSourcePolicy() !== $snapshot->envSourcePolicy()) {
            throw BootstrapException::withReason(
                BootstrapException::REASON_ENV_SOURCE_POLICY_INVALID,
            );
        }

        $resolution = $this->resolve($bootstrapConfig);
        $manifest = $resolution->manifest();

        $projectTargets = $snapshot->effectiveProjectTargets();

        $projectModulePlans = [
            AppTarget::Console->value => $resolution->plan(),
        ];

        foreach ($projectTargets as $target) {
            if ($target === AppTarget::Console->value) {
                continue;
            }

            $targetInput = new BootstrapInput(
                applicationRoot: $snapshot->applicationRoot(),
                appTarget: AppTarget::fromString($target),
            );

            try {
                $targetBootstrapConfig = $bootstrapConfigResolver->resolve(
                    input: $targetInput,
                    kernelConfig: $kernelConfig,
                    snapshot: $snapshot,
                );
            } catch (BootstrapException $exception) {
                /*
                 * With the shared source already validated and no explicit
                 * target-local input overrides, this reason represents an
                 * invalid target-local module override selection.
                 *
                 * Unrelated Bootstrap failures remain fail-closed.
                 */
                if ($exception->reason() !== BootstrapException::REASON_OVERRIDES_INVALID) {
                    throw $exception;
                }

                continue;
            }

            try {
                $targetResolution = $this->resolveTargetLocal(
                    bootstrapConfig: $targetBootstrapConfig,
                    manifest: $manifest,
                );
            } catch (
                ModePresetNotFoundException
                |ModePresetInvalidException
                |InvalidModuleSelectionException
                |ModuleConflictException
                |ModuleRequiredMissingException
                |ModuleCycleDetectedException $exception
            ) {
                $this->logResolutionFailure(
                    $exception,
                    $targetBootstrapConfig,
                );

                continue;
            }

            $projectModulePlans[$target] = $targetResolution->plan();
        }

        return new ModuleResolution(
            manifest: $manifest,
            plan: $resolution->plan(),
            projectTargets: $projectTargets,
            projectModulePlans: $projectModulePlans,
        );
    }

    public function resolveSelection(
        BootstrapConfig $bootstrapConfig,
    ): ModuleSelection {
        $this->assertSupportedDiscoverySource();

        $namespace = $this->presetNamespaceResolver->resolve(
            $bootstrapConfig->preset(),
        );

        $preset = $this->presetLoaderFactory
            ->createFor(
                $bootstrapConfig,
                $namespace,
            )
            ->load(
                $bootstrapConfig->preset(),
            );

        return $this->moduleSelectionFactory->create(
            preset: $preset,
            overrides: $bootstrapConfig->moduleOverrides(),
            target: $bootstrapConfig->appTarget(),
        );
    }

    /**
     * Resolves one explicit target without emitting resolution observability.
     *
     * An explicitly supplied installed manifest is reused without invoking
     * installed metadata discovery again.
     *
     * Without a supplied manifest, discovery occurs only after Phase A
     * module selection has completed successfully.
     */
    private function resolveTargetLocal(
        BootstrapConfig $bootstrapConfig,
        ?ModuleManifest $manifest,
    ): ModuleResolution {
        $selection = $this->resolveSelection($bootstrapConfig);
        $manifest ??= $this->manifestReader->read();

        $plan = $this->modulePlanResolver->resolve(
            app: $bootstrapConfig->appTarget()->value,
            manifest: $manifest,
            selection: $selection,
        );

        ModuleSelectionFactory::assertTargetModuleRole(
            $bootstrapConfig->appTarget(),
            $plan->enabled(),
        );

        return new ModuleResolution(
            manifest: $manifest,
            plan: $plan,
            projectTargets: [],
            projectModulePlans: [],
        );
    }

    private function assertSupportedDiscoverySource(): void
    {
        if (
            $this->discoverySource !== self::DISCOVERY_SOURCE_COMPOSER
            || !\in_array($this->discoverySource, $this->allowedDiscoverySources, true)
        ) {
            throw ModuleDiscoverySourceUnsupportedException::forSource(
                source: $this->discoverySource,
                allowedSources: $this->allowedDiscoverySources,
            );
        }
    }

    private function safeStartSpan(): ?SpanInterface
    {
        try {
            return $this->tracer->startSpan(
                self::SPAN_MODULES_RESOLVE,
                [
                    'operation' => self::OPERATION_RESOLVE,
                ],
            );
        } catch (\Throwable) {
            return null;
        }
    }

    private function safeStartTimer(): mixed
    {
        try {
            return $this->stopwatch->start();
        } catch (\Throwable) {
            /*
             * Stopwatch is used only for ModulePlan duration observability.
             * Timing failure must not replace module resolution outcomes.
             */
            return null;
        }
    }

    private function safeStopTimer(mixed $startedAt): int
    {
        if (!\is_int($startedAt)) {
            return 0;
        }

        try {
            $durationMs = $this->stopwatch->stop($startedAt);

            return $durationMs >= 0 ? $durationMs : 0;
        } catch (\Throwable) {
            /*
             * Stopwatch is used only for ModulePlan duration observability.
             * Timing failure is represented as unavailable duration.
             */
            return 0;
        }
    }

    private function emitResolutionObservabilityForStartedAt(
        ?SpanInterface $span,
        mixed $startedAt,
        string $outcome,
    ): void {
        $durationMs = $this->safeStopTimer($startedAt);

        $this->safeFinishSpan(
            $span,
            $outcome,
        );

        $this->emitResolutionSummary(
            $outcome,
            $durationMs,
        );
    }

    private function safeFinishSpan(
        ?SpanInterface $span,
        string $outcome,
    ): void {
        if ($span === null) {
            return;
        }

        try {
            $span->setAttributes(
                self::resolutionObservabilityAttributes($outcome),
            );
        } catch (\Throwable) {
        }

        try {
            $span->end();
        } catch (\Throwable) {
        }
    }

    /**
     * @return array{
     *     operation: string,
     *     outcome: string
     * }
     */
    private static function resolutionObservabilityAttributes(
        string $outcome,
    ): array {
        return [
            'operation' => self::OPERATION_RESOLVE,
            'outcome' => $outcome,
        ];
    }

    /**
     * Emits safe Kernel ModulePlan resolution summary metrics.
     *
     * The payload is intentionally summary-only:
     *
     * - no module ids;
     * - no preset name;
     * - no app target;
     * - no resolved filesystem paths;
     * - no Composer metadata;
     * - no preset payload;
     * - no exception message;
     * - no stack trace.
     *
     * Observability port failures are swallowed so telemetry cannot change
     * ModulePlan resolution failure precedence.
     */
    private function emitResolutionSummary(string $outcome, int $durationMs): void
    {
        $labels = [
            'operation' => self::OPERATION_RESOLVE,
            'outcome' => $outcome,
        ];

        try {
            $this->meter->increment('kernel.modules_resolve_total', 1, $labels);
            $this->meter->observe('kernel.modules_resolve_duration_ms', $durationMs, $labels);
        } catch (\Throwable) {
        }
    }

    private function logResolutionFailure(
        ModuleResolutionException $exception,
        BootstrapConfig $bootstrapConfig,
    ): void {
        $context = [
            'code' => $exception->errorCode(),
            'reason' => $exception->reason(),
            'presetName' => self::safePresetNameForLog($bootstrapConfig->preset()),
        ];

        $moduleIds = self::moduleIdsFromExceptionContext($exception->context());

        if ($moduleIds !== []) {
            $context['moduleIds'] = $moduleIds;
        }

        try {
            $this->logger->warning(
                'coretsia.kernel.modules.resolve_failed',
                $context,
            );
        } catch (\Throwable) {
            /*
             * Logging is optional and must not affect ModulePlan resolution.
             */
        }
    }

    private static function outcomeForException(ModuleResolutionException $exception): string
    {
        return match (true) {
            $exception instanceof ModuleDiscoverySourceUnsupportedException => 'discovery_source_unsupported',
            $exception instanceof ModePresetNotFoundException => 'preset_not_found',
            $exception instanceof ModePresetInvalidException => 'preset_invalid',
            $exception instanceof CanonicalPresetOverrideException => 'preset_invalid',
            $exception instanceof InvalidModuleSelectionException => 'selection_invalid',
            $exception instanceof ModuleManifestInvalidException => 'manifest_invalid',
            $exception instanceof ModuleConflictException => 'conflict',
            $exception instanceof ModuleRequiredMissingException => 'required_missing',
            $exception instanceof ModuleCycleDetectedException => 'cycle',
            default => 'manifest_invalid',
        };
    }

    /**
     * @param array<string, mixed> $modulesConfig
     */
    private static function readDiscoverySource(array $modulesConfig): string
    {
        $discovery = $modulesConfig['discovery'] ?? null;

        if (!\is_array($discovery) || \array_is_list($discovery)) {
            return self::INVALID_SOURCE_PLACEHOLDER;
        }

        $source = $discovery['source'] ?? null;

        if (!\is_string($source) || !self::isSafeDiscoverySource($source)) {
            return self::INVALID_SOURCE_PLACEHOLDER;
        }

        return $source;
    }

    /**
     * @param array<string, mixed> $modulesConfig
     *
     * @return list<string>
     */
    private static function readAllowedDiscoverySources(array $modulesConfig): array
    {
        $discovery = $modulesConfig['discovery'] ?? null;

        if (!\is_array($discovery) || \array_is_list($discovery)) {
            return [];
        }

        $allowedSources = $discovery['allowed_sources'] ?? null;

        if (!\is_array($allowedSources) || !\array_is_list($allowedSources)) {
            return [];
        }

        $set = [];

        foreach ($allowedSources as $source) {
            if (!\is_string($source) || !self::isSafeDiscoverySource($source)) {
                continue;
            }

            $set[$source] = true;
        }

        $sources = \array_keys($set);

        \usort(
            $sources,
            static fn (string $a, string $b): int => \strcmp($a, $b),
        );

        return $sources;
    }

    private static function isSafeDiscoverySource(string $source): bool
    {
        if ($source === '') {
            return false;
        }

        if (\strlen($source) > 64) {
            return false;
        }

        if (!self::isAsciiLowerAlpha($source[0])) {
            return false;
        }

        return \strspn($source, 'abcdefghijklmnopqrstuvwxyz0123456789_-') === \strlen($source);
    }

    private static function safePresetNameForLog(string $preset): string
    {
        if ($preset === '') {
            return 'invalid';
        }

        if (\strlen($preset) > 64) {
            return 'invalid';
        }

        if (!self::isAsciiLowerAlpha($preset[0])) {
            return 'invalid';
        }

        if (\str_contains($preset, '..')) {
            return 'invalid';
        }

        if (\strspn($preset, 'abcdefghijklmnopqrstuvwxyz0123456789-') !== \strlen($preset)) {
            return 'invalid';
        }

        return $preset;
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return list<string>
     */
    private static function moduleIdsFromExceptionContext(array $context): array
    {
        $moduleIds = [];

        foreach (
            [
                'moduleId',
                'firstModuleId',
                'secondModuleId',
                'lowerModuleId',
                'higherModuleId',
                'missingModuleId',
                'requiredByModuleId',
                'excludedModuleId',
            ] as $key
        ) {
            $value = $context[$key] ?? null;

            if (\is_string($value) && self::isValidModuleIdString($value)) {
                $moduleIds[$value] = true;
            }
        }

        $listValue = $context['moduleIds'] ?? null;

        if (\is_array($listValue) && \array_is_list($listValue)) {
            foreach ($listValue as $value) {
                if (\is_string($value) && self::isValidModuleIdString($value)) {
                    $moduleIds[$value] = true;
                }
            }
        }

        $out = \array_keys($moduleIds);

        \usort(
            $out,
            static fn (string $a, string $b): int => \strcmp($a, $b),
        );

        return $out;
    }

    private static function isValidModuleIdString(string $value): bool
    {
        try {
            return ModuleId::fromString($value)->value() === $value;
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    private static function isAsciiLowerAlpha(string $char): bool
    {
        return $char >= 'a' && $char <= 'z';
    }
}
