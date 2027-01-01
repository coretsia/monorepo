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

use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsRequest;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\BootstrapInput;
use Coretsia\Kernel\Ops\KernelOpsExecutionServices;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Platform\Routing\Console\RoutesCompileCommand;
use PHPUnit\Framework\TestCase;

final class KernelOpsHashUsesSingleModuleResolutionSnapshotTest extends TestCase
{
    public static int $bootstrapReads = 0;

    public function testConsoleHashMatchesCanonicalCompositionFingerprintWithoutCurrentGeneration(): void
    {
        $root = ArtifactPipelineTestSupport::temporaryRoot('hash-console-composition-snapshot');
        self::$bootstrapReads = 0;

        try {
            ArtifactPipelineTestSupport::writePhpReturn(
                $root . '/config/logging.php',
                ['driver' => 'null'],
            );
            self::assertIsInt(
                \file_put_contents(
                    $root . '/config/app.php',
                    '<?php ++\\' . self::class . '::$bootstrapReads; return '
                    . \var_export([
                        'preset' => 'micro',
                        'activeTargets' => ['web'],
                    ], true) . ';',
                ),
            );

            $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));
            $ops = $host->get(KernelOpsInterface::class);
            $execution = $host->get(KernelOpsExecutionServices::class);

            self::assertInstanceOf(KernelOpsInterface::class, $ops);
            self::assertInstanceOf(KernelOpsExecutionServices::class, $execution);
            self::assertDirectoryDoesNotExist($root . '/var/cache');

            self::$bootstrapReads = 0;

            $input = new BootstrapInput($root, AppTarget::Console);
            $kernelConfig = $execution->kernelConfig();
            $snapshot = $execution->bootstrapSourceResolver()->resolve($input, $kernelConfig);
            $bootstrapConfig = $execution->bootstrapConfigResolver()->resolve(
                $input,
                $kernelConfig,
                $snapshot,
            );

            $resolution = $execution->moduleResolutionOrchestrator()->resolveForContainerComposition(
                bootstrapConfig: $bootstrapConfig,
                snapshot: $snapshot,
                bootstrapConfigResolver: $execution->bootstrapConfigResolver(),
                kernelConfig: $kernelConfig,
            );

            self::assertSame(['console', 'web'], $resolution->projectTargets());
            self::assertFalse($resolution->plan()->hasEnabledModule('platform.routing'));
            self::assertTrue($resolution->projectModulePlans()['web']->hasEnabledModule('platform.routing'));

            $configSources = $execution->configSourceLocationBuilder()->build(
                $bootstrapConfig,
                $resolution,
            );
            $env = $snapshot->envRepository();

            $compiled = $execution->configKernel()->compile(
                bootstrapConfig: $bootstrapConfig,
                modulePlan: $resolution->plan(),
                env: $env,
                configSources: $configSources,
                explain: false,
            );

            self::assertTrue($compiled['validation']->isSuccess());

            $graph = $execution->runtimeContainerGraphCompiler()->compile(
                moduleResolution: $resolution,
                compiledConfig: $compiled['config'],
                applicationRoot: $bootstrapConfig->applicationRoot(),
            );

            self::assertArrayHasKey(RoutesCompileCommand::class, $graph->toArray()['services']);

            $fingerprintInput = $execution->configFingerprintInputBuilder()->build(
                bootstrapConfig: $bootstrapConfig,
                modulePlan: $resolution->plan(),
                containerGraph: $graph,
                env: $env,
                kernelConfig: $kernelConfig,
                compiledConfig: $compiled,
                configSources: $configSources,
            );
            $expected = $execution->fingerprintCalculator()->calculate($fingerprintInput);

            self::assertSame(1, self::$bootstrapReads);
            self::assertDirectoryDoesNotExist($root . '/var/cache');

            self::$bootstrapReads = 0;

            $hash = $ops->hashConfig(new KernelOpsRequest('console'));

            self::assertSame('success', $hash->outcome());
            self::assertSame(['generation_id' => $expected], $hash->data());
            self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $expected);
            self::assertSame(1, self::$bootstrapReads);
            self::assertDirectoryDoesNotExist($root . '/var/cache');
        } finally {
            self::$bootstrapReads = 0;
            ArtifactPipelineTestSupport::removeTree($root);
        }
    }

    public function testHashUsesOnePreparedModuleResolutionAndFingerprintCalculatorDoesNotDiscoverModules(): void
    {
        $facade = self::source('../../src/Ops/KernelOpsFacade.php');
        $calculator = self::source('../../src/Artifacts/Fingerprint/FingerprintCalculator.php');
        $orchestrator = self::source('../../src/Module/ModuleResolutionOrchestrator.php');

        $hash = self::between($facade, 'public function hashConfig', 'public function verifyCache');

        self::assertSame(1, \preg_match_all('/\$this->prepareConfigOperation\s*\(/', $hash));
        self::assertSame(1, \preg_match_all('/\$this->configKernel->compile\s*\(/', $hash));
        self::assertMatchesRegularExpression(
            '/\$prepared\s*=\s*\$this->prepareConfigOperation\(\s*'
            . 'input:\s*\$input\s*,\s*markPreset:\s*\$markPreset\s*,\s*'
            . 'forContainerComposition:\s*true\s*,?\s*\)\s*;/s',
            $hash,
        );
        self::assertStringContainsString(
            "moduleResolution: \$prepared['moduleResolution']",
            $hash,
        );
        self::assertSame(
            1,
            \preg_match_all('/\$this->manifestReader->read\s*\(/', $orchestrator),
        );
        self::assertStringContainsString(
            "modulePlan: \$prepared['moduleResolution']->plan()",
            $hash,
        );
        self::assertSame(1, \preg_match_all('/\$this->runtimeContainerGraphCompiler->compile\s*\(/', $hash));
        self::assertSame(1, \preg_match_all('/\$this->configFingerprintInputBuilder->build\s*\(/', $hash));
        self::assertSame(1, \preg_match_all('/\$this->fingerprintCalculator->calculate\s*\(/', $hash));
        self::assertStringContainsString(
            "configSources: \$prepared['configSources']",
            $hash,
        );

        $prepare = self::between($facade, 'private function prepareConfigOperation', 'private function successResult');

        self::assertSame(1, \preg_match_all('/\$this->bootstrapSourceResolver->resolve\s*\(/', $prepare));
        self::assertSame(1, \preg_match_all('/\$this->bootstrapConfigResolver->resolve\s*\(/', $prepare));
        self::assertSame(1, \preg_match_all('/\$this->moduleResolutionOrchestrator->resolve\s*\(/', $prepare));
        self::assertSame(
            1,
            \preg_match_all('/\$this->moduleResolutionOrchestrator->resolveForContainerComposition\s*\(/', $prepare),
        );
        self::assertSame(1, \preg_match_all('/\$this->configSourceLocationBuilder->build\s*\(/', $prepare));
        self::assertMatchesRegularExpression(
            '/\$moduleResolution\s*=\s*\$forContainerComposition\s*&&\s*'
            . '\$bootstrapConfig->appTarget\(\)\s*===\s*AppTarget::Console\s*'
            . '\?\s*\$this->moduleResolutionOrchestrator->resolveForContainerComposition\(\s*'
            . 'bootstrapConfig:\s*\$bootstrapConfig\s*,\s*'
            . 'snapshot:\s*\$snapshot\s*,\s*'
            . 'bootstrapConfigResolver:\s*\$this->bootstrapConfigResolver\s*,\s*'
            . 'kernelConfig:\s*\$this->kernelConfig\s*,?\s*\)\s*'
            . ':\s*\$this->moduleResolutionOrchestrator->resolve\(\s*\$bootstrapConfig\s*,?\s*\)\s*;/s',
            $prepare,
        );

        self::assertStringNotContainsString('ModuleResolutionOrchestrator', $calculator);
        self::assertStringNotContainsString('ManifestReaderInterface', $calculator);
        self::assertStringNotContainsString('ComposerManifestReader', $calculator);
    }

    private static function source(string $relative): string
    {
        $source = \file_get_contents(__DIR__ . '/' . $relative);
        self::assertIsString($source);

        return $source;
    }

    private static function between(string $source, string $start, string $end): string
    {
        $from = \strpos($source, $start);
        self::assertIsInt($from);
        $to = \strpos($source, $end, $from + \strlen($start));

        return $to === false ? \substr($source, $from) : \substr($source, $from, $to - $from);
    }
}
