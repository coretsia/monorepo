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

use Coretsia\Contracts\Module\ManifestReaderInterface;
use Coretsia\Contracts\Module\ModuleManifest;
use Coretsia\Foundation\Observability\Metrics\NoopMeter;
use Coretsia\Foundation\Observability\Tracing\NoopTracer;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Module\Exception\ModuleDiscoverySourceUnsupportedException;
use Coretsia\Kernel\Module\ModePresetLoaderFactory;
use Coretsia\Kernel\Module\ModePresetSchemaValidator;
use Coretsia\Kernel\Module\ModuleGraphResolver;
use Coretsia\Kernel\Module\ModuleIdSetNormalizer;
use Coretsia\Kernel\Module\ModulePlanResolver;
use Coretsia\Kernel\Module\ModuleResolutionOrchestrator;
use Coretsia\Kernel\Module\ModuleSelectionFactory;
use Coretsia\Kernel\Module\Preset\PresetNamespaceResolver;
use Coretsia\Kernel\Module\TopologicalSorter;
use Coretsia\Kernel\Tests\Support\ModeInfrastructureTestSupport;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class ModuleResolutionOrchestratorTest extends TestCase
{
    public function testPreservesSingleManifestDiscoverySnapshotAndPassesOnlyResolvedPlanToRuntime(): void
    {
        $package = ModeInfrastructureTestSupport::root();
        $app = ModeInfrastructureTestSupport::root();
        try {
            $presetReadLog = $package . '/preset-reads.log';

            ModeInfrastructureTestSupport::write(
                $package . '/resources/modes/micro.php',
                '<?php file_put_contents(' . \var_export($presetReadLog, true) . ', "1", FILE_APPEND); return '
                . \var_export(
                    ModeInfrastructureTestSupport::payload(
                        'micro',
                        ['core.kernel'],
                        [],
                        [
                            'api' => [],
                            'console' => [],
                            'web' => ['platform.http'],
                            'worker' => ['platform.worker'],
                        ],
                    ),
                    true,
                ) . ';',
            );
            $manifest = ModeInfrastructureTestSupport::manifest([
                ModeInfrastructureTestSupport::descriptor('core.foundation'),
                ModeInfrastructureTestSupport::descriptor('core.kernel', ['core.foundation']),
                ModeInfrastructureTestSupport::descriptor('platform.http', ['core.kernel']),
                ModeInfrastructureTestSupport::descriptor('platform.worker', ['core.kernel']),
            ]);
            $reader = new class ($manifest) implements ManifestReaderInterface {
                public int $reads = 0;

                public function __construct(private ModuleManifest $manifest)
                {
                }

                public function read(): ModuleManifest
                {
                    ++$this->reads;
                    return $this->manifest;
                }
            };
            $orchestrator = self::orchestrator(
                $package,
                $reader,
            );
            $result = $orchestrator->resolve(
                ModeInfrastructureTestSupport::bootstrap($app, appTarget: AppTarget::Web),
            );
            self::assertSame(1, $reader->reads);
            self::assertFileExists($presetReadLog);
            self::assertSame('1', \file_get_contents($presetReadLog));
            self::assertSame($manifest, $result->manifest());
            self::assertSame('web', $result->plan()->app());
            self::assertSame([], $result->projectTargets());
            self::assertSame([], $result->projectModulePlans());
            self::assertSame(
                ['core.foundation', 'core.kernel', 'platform.http'],
                ModeInfrastructureTestSupport::values($result->plan()->enabled()),
            );
            self::assertSame(
                ['core.foundation', 'core.kernel', 'platform.http'],
                ModeInfrastructureTestSupport::values(
                    $result->plan()->topologicalOrder(),
                ),
            );
        } finally {
            ModeInfrastructureTestSupport::remove($package);
            ModeInfrastructureTestSupport::remove($app);
        }
    }

    public function testResolveSelectionUsesPhaseAPathWithoutReadingManifest(): void
    {
        $package = ModeInfrastructureTestSupport::root();
        $app = ModeInfrastructureTestSupport::root();

        try {
            ModeInfrastructureTestSupport::writePreset(
                $package . '/resources/modes/micro.php',
                'micro',
                ['core.kernel'],
                [],
                [
                    'api' => [],
                    'console' => [],
                    'web' => ['platform.http'],
                    'worker' => ['platform.worker'],
                ],
            );

            $manifest = ModeInfrastructureTestSupport::manifest([]);
            $reader = new class ($manifest) implements ManifestReaderInterface {
                public int $reads = 0;

                public function __construct(private ModuleManifest $manifest)
                {
                }

                public function read(): ModuleManifest
                {
                    ++$this->reads;

                    return $this->manifest;
                }
            };

            $orchestrator = self::orchestrator(
                $package,
                $reader,
            );

            $selection = $orchestrator->resolveSelection(
                ModeInfrastructureTestSupport::bootstrap($app, appTarget: AppTarget::Worker),
            );

            self::assertSame(0, $reader->reads);
            self::assertSame(
                ['core.kernel', 'platform.worker'],
                ModeInfrastructureTestSupport::values($selection->roots()),
            );
            self::assertSame(
                [],
                ModeInfrastructureTestSupport::values($selection->excluded()),
            );
        } finally {
            ModeInfrastructureTestSupport::remove($package);
            ModeInfrastructureTestSupport::remove($app);
        }
    }

    public function testResolveSelectionRejectsUnsupportedDiscoveryBeforePresetLoading(): void
    {
        $package = ModeInfrastructureTestSupport::root();
        $app = ModeInfrastructureTestSupport::root();

        try {
            $reader = new class () implements ManifestReaderInterface {
                public function read(): ModuleManifest
                {
                    throw new \LogicException('manifest must not be read');
                }
            };

            $orchestrator = self::orchestrator(
                $package,
                $reader,
                'filesystem',
                ['composer'],
            );

            $this->expectException(ModuleDiscoverySourceUnsupportedException::class);
            $orchestrator->resolveSelection(
                ModeInfrastructureTestSupport::bootstrap($app),
            );
        } finally {
            ModeInfrastructureTestSupport::remove($package);
            ModeInfrastructureTestSupport::remove($app);
        }
    }

    public function testResolveUsesExtractedSelectionPathExactlyOnce(): void
    {
        $path = new \ReflectionClass(ModuleResolutionOrchestrator::class)->getFileName();

        self::assertIsString($path);

        $source = \file_get_contents($path);

        self::assertIsString($source);
        self::assertSame(
            1,
            \substr_count(
                $source,
                '$this->resolveSelection($bootstrapConfig)',
            ),
        );

        $resolveStart = \strpos($source, 'public function resolve(');
        $compositionStart = \strpos($source, 'public function resolveForContainerComposition(');
        $selectionStart = \strpos($source, 'public function resolveSelection(');
        $targetLocalStart = \strpos($source, 'private function resolveTargetLocal(');
        $targetLocalEnd = \strpos($source, 'private function assertSupportedDiscoverySource(');

        self::assertIsInt($resolveStart);
        self::assertIsInt($compositionStart);
        self::assertIsInt($selectionStart);
        self::assertIsInt($targetLocalStart);
        self::assertIsInt($targetLocalEnd);

        $resolveSource = \substr(
            $source,
            $resolveStart,
            $compositionStart - $resolveStart,
        );
        $compositionSource = \substr(
            $source,
            $compositionStart,
            $selectionStart - $compositionStart,
        );
        $selectionSource = \substr(
            $source,
            $selectionStart,
            $targetLocalStart - $selectionStart,
        );
        $targetLocalSource = \substr(
            $source,
            $targetLocalStart,
            $targetLocalEnd - $targetLocalStart,
        );

        self::assertSame(1, \preg_match_all('/\$this->resolveTargetLocal\s*\(/', $resolveSource));
        self::assertSame(2, \preg_match_all('/\$this->resolve\s*\(/', $compositionSource));
        self::assertSame(1, \preg_match_all('/\$bootstrapConfigResolver->resolve\s*\(/', $compositionSource));
        self::assertSame(1, \substr_count($compositionSource, 'return $this->resolve($bootstrapConfig);'));
        self::assertMatchesRegularExpression(
            '/if\s*\(\$bootstrapConfig->appTarget\(\)\s*!==\s*AppTarget::Console\)\s*\{\s*'
            . 'return \$this->resolve\(\$bootstrapConfig\);\s*}/',
            $compositionSource,
        );
        self::assertSame(1, \substr_count($compositionSource, '$resolution = $this->resolve($bootstrapConfig);'));
        self::assertSame(1, \preg_match_all('/\$this->resolveTargetLocal\s*\(/', $compositionSource));

        self::assertStringContainsString('$manifest = $resolution->manifest();', $compositionSource);
        self::assertMatchesRegularExpression(
            '/\$targetInput\s*=\s*new\s+BootstrapInput\s*\(\s*'
            . 'applicationRoot:\s*\$snapshot->applicationRoot\(\)\s*,\s*'
            . 'appTarget:\s*AppTarget::fromString\(\$target\)\s*,?\s*\)\s*;/s',
            $compositionSource,
        );
        self::assertMatchesRegularExpression(
            '/\$targetBootstrapConfig\s*=\s*\$bootstrapConfigResolver->resolve\(\s*'
            . 'input:\s*\$targetInput\s*,\s*'
            . 'kernelConfig:\s*\$kernelConfig\s*,\s*'
            . 'snapshot:\s*\$snapshot\s*,?\s*\)/s',
            $compositionSource,
        );
        self::assertMatchesRegularExpression(
            '/\$targetResolution\s*=\s*\$this->resolveTargetLocal\s*\(\s*'
            . 'bootstrapConfig:\s*\$targetBootstrapConfig\s*,\s*'
            . 'manifest:\s*\$manifest\s*,?\s*\)\s*;/s',
            $compositionSource,
        );
        self::assertMatchesRegularExpression(
            '/if\s*\(\$target\s*===\s*AppTarget::Console->value\)\s*\{\s*continue;\s*}/',
            $compositionSource,
        );

        self::assertSame(1, \preg_match_all('/\$this->moduleSelectionFactory->create\s*\(/', $source));
        self::assertSame(1, \preg_match_all('/\$this->manifestReader->read\s*\(/', $source));
        self::assertSame(1, \preg_match_all('/\$this->modulePlanResolver->resolve\s*\(/', $source));

        self::assertStringContainsString(
            '$this->moduleSelectionFactory->create(',
            $selectionSource,
        );
        self::assertStringContainsString(
            'target: $bootstrapConfig->appTarget(),',
            $selectionSource,
        );
        self::assertStringNotContainsString(
            '$this->manifestReader',
            $selectionSource,
        );
        self::assertStringNotContainsString(
            '$this->modulePlanResolver',
            $selectionSource,
        );
        self::assertStringNotContainsString(
            '$this->resolveTargetLocal(',
            $selectionSource,
        );

        self::assertStringContainsString(
            '$selection = $this->resolveSelection($bootstrapConfig);',
            $targetLocalSource,
        );
        self::assertStringContainsString(
            '$manifest ??= $this->manifestReader->read();',
            $targetLocalSource,
        );
        self::assertStringContainsString(
            '$this->modulePlanResolver->resolve(',
            $targetLocalSource,
        );
    }

    /**
     * @param list<string> $allowedSources
     */
    private static function orchestrator(
        string $package,
        ManifestReaderInterface $reader,
        string $source = 'composer',
        array $allowedSources = ['composer'],
    ): ModuleResolutionOrchestrator {
        return new ModuleResolutionOrchestrator(
            presetLoaderFactory: new ModePresetLoaderFactory(
                $package,
                [
                    'schema_version' => 1,
                    'defaults_path' => 'resources/modes',
                    'overrides_path' => 'config/modes',
                ],
                new ModePresetSchemaValidator(),
            ),
            presetNamespaceResolver: new PresetNamespaceResolver(),
            moduleSelectionFactory: new ModuleSelectionFactory(
                new ModuleIdSetNormalizer(),
            ),
            manifestReader: $reader,
            modulePlanResolver: new ModulePlanResolver(
                new ModuleGraphResolver(new TopologicalSorter()),
            ),
            tracer: new NoopTracer(),
            meter: new NoopMeter(),
            stopwatch: new Stopwatch(),
            logger: new NullLogger(),
            modulesConfig: [
                'discovery' => [
                    'source' => $source,
                    'allowed_sources' => $allowedSources,
                ],
            ],
        );
    }
}
