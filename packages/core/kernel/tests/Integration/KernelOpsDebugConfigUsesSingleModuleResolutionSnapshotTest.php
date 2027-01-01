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
use Coretsia\Contracts\Kernel\Ops\OpsResult;
use Coretsia\Kernel\Config\Explain\ConfigExplainer;
use Coretsia\Kernel\Ops\KernelOpsFacade;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

final class KernelOpsDebugConfigUsesSingleModuleResolutionSnapshotTest extends TestCase
{
    public static int $bootstrapReads = 0;
    public static int $foreignPresetReads = 0;

    public function testConsoleExplanationDoesNotResolveForeignProjectTargets(): void
    {
        $root = ArtifactPipelineTestSupport::temporaryRoot('debug-console-target-local');
        self::$bootstrapReads = 0;
        self::$foreignPresetReads = 0;

        try {
            ArtifactPipelineTestSupport::writePhpReturn(
                $root . '/config/logging.php',
                ['driver' => 'null'],
            );

            self::assertTrue(\mkdir($root . '/config/modes', 0777, true));

            $preset = require \dirname(__DIR__, 2) . '/resources/modes/micro.php';
            $preset['name'] = 'snapshot-probe';

            self::assertIsInt(
                \file_put_contents(
                    $root . '/config/modes/snapshot-probe.php',
                    '<?php ++\\' . self::class . '::$foreignPresetReads; return '
                    . \var_export($preset, true) . ';',
                ),
            );
            self::assertIsInt(
                \file_put_contents(
                    $root . '/config/app.php',
                    '<?php ++\\' . self::class . '::$bootstrapReads; return '
                    . \var_export([
                        'preset' => 'micro',
                        'activeTargets' => ['web'],
                        'presets' => ['web' => 'snapshot-probe'],
                    ], true) . ';',
                ),
            );

            $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));
            $ops = $host->get(KernelOpsInterface::class);

            self::assertInstanceOf(KernelOpsInterface::class, $ops);
            self::assertGreaterThan(0, self::$foreignPresetReads);

            self::$bootstrapReads = 0;
            self::$foreignPresetReads = 0;

            $result = $ops->debugConfig(new KernelOpsRequest('console'));

            self::assertSame('success', $result->outcome());
            self::assertSame(['explain'], \array_keys($result->data()));
            self::assertIsArray($result->data()['explain']);
            self::assertNotEmpty($result->data()['explain']);
            self::assertSame(1, self::$bootstrapReads);
            self::assertSame(0, self::$foreignPresetReads);
            self::assertDirectoryDoesNotExist($root . '/var/cache/console');
        } finally {
            self::$bootstrapReads = 0;
            self::$foreignPresetReads = 0;
            ArtifactPipelineTestSupport::removeTree($root);
        }
    }

    public function testDebugUsesOneResolutionPlanAndSafeExplainProjection(): void
    {
        $facadeSource = self::source('../../src/Ops/KernelOpsFacade.php');
        $debug = self::between($facadeSource, 'public function debugConfig', 'public function compileConfig');
        $prepare = self::between(
            $facadeSource,
            'private function prepareConfigOperation',
            'private function successResult',
        );

        self::assertSame(1, \preg_match_all('/\$this->prepareConfigOperation\s*\(/', $debug));
        self::assertSame(1, \preg_match_all('/\$this->configKernel->compile\s*\(/', $debug));
        self::assertMatchesRegularExpression(
            '/\$prepared\s*=\s*\$this->prepareConfigOperation\(\s*'
            . 'input:\s*\$input\s*,\s*markPreset:\s*\$markPreset\s*,\s*'
            . 'forContainerComposition:\s*false\s*,?\s*\)\s*;/s',
            $debug,
        );
        self::assertStringContainsString(
            "modulePlan: \$prepared['moduleResolution']->plan()",
            $debug,
        );
        self::assertStringContainsString(
            "configSources: \$prepared['configSources']",
            $debug,
        );
        self::assertStringContainsString('explain: true', $debug);
        self::assertStringNotContainsString('moduleResolutionOrchestrator->', $debug);

        self::assertSame(1, \preg_match_all('/\$this->bootstrapSourceResolver->resolve\s*\(/', $prepare));
        self::assertSame(1, \preg_match_all('/\$this->bootstrapConfigResolver->resolve\s*\(/', $prepare));
        self::assertSame(1, \preg_match_all('/\$this->moduleResolutionOrchestrator->resolve\s*\(/', $prepare));
        self::assertSame(
            1,
            \preg_match_all('/\$this->moduleResolutionOrchestrator->resolveForContainerComposition\s*\(/', $prepare),
        );
        self::assertStringContainsString(
            '$forContainerComposition && $bootstrapConfig->appTarget() === AppTarget::Console',
            $prepare,
        );
        self::assertSame(1, \preg_match_all('/\$this->configSourceLocationBuilder->build\s*\(/', $prepare));

        $facade = new ReflectionClass(KernelOpsFacade::class)->newInstanceWithoutConstructor();
        $success = new ReflectionMethod(KernelOpsFacade::class, 'successResult');

        $result = $success->invoke(
            $facade,
            'config.debug',
            'console',
            'test',
            [
                'explain' => [
                    'zeta' => ['path' => 'config/modes/test.php'],
                    'alpha' => ['source' => 'package-default'],
                ],
            ],
        );

        self::assertInstanceOf(OpsResult::class, $result);
        self::assertSame(['alpha', 'zeta'], \array_keys($result->data()['explain']));

        $orchestrator = self::source('../../src/Module/ModuleResolutionOrchestrator.php');

        self::assertSame(
            1,
            \preg_match_all('/\$this->manifestReader->read\s*\(/', $orchestrator),
        );

        $rawConfigValue = 'raw-config-secret-value';
        $rawEnvValue = 'raw-env-secret-value';

        $safeExplain = new ConfigExplainer()->explain(
            config: [
                'kernel' => [
                    'config_secret' => $rawConfigValue,
                    'env_secret' => $rawEnvValue,
                ],
            ],
            sources: [],
        );

        $safeResult = $success->invoke(
            $facade,
            'config.debug',
            'console',
            'test',
            ['explain' => $safeExplain],
        );

        self::assertInstanceOf(OpsResult::class, $safeResult);

        $safeSurface = \var_export($safeResult->data(), true);

        self::assertStringNotContainsString($rawConfigValue, $safeSurface);
        self::assertStringNotContainsString($rawEnvValue, $safeSurface);

        $absolute = \DIRECTORY_SEPARATOR === '\\'
            ? 'C:\\private\\raw-config.php'
            : '/private/raw-config.php';

        try {
            $success->invoke(
                $facade,
                'config.debug',
                'console',
                'test',
                ['explain' => ['path' => $absolute, 'raw' => 'raw-secret']],
            );

            self::fail('Absolute/raw debug explain data must not cross OpsResult.');
        } catch (\InvalidArgumentException) {
            self::assertTrue(true);
        }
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
