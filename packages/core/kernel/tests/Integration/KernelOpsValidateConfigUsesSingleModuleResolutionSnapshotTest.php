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
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use PHPUnit\Framework\TestCase;

final class KernelOpsValidateConfigUsesSingleModuleResolutionSnapshotTest extends TestCase
{
    public static int $bootstrapReads = 0;
    public static int $foreignPresetReads = 0;

    public function testConsoleValidationDoesNotResolveForeignProjectTargets(): void
    {
        $root = ArtifactPipelineTestSupport::temporaryRoot('validate-console-target-local');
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

            $result = $ops->validateConfig(new KernelOpsRequest('console'));

            self::assertSame('success', $result->outcome());
            self::assertTrue($result->data()['valid']);
            self::assertSame(1, self::$bootstrapReads);
            self::assertSame(0, self::$foreignPresetReads);
            self::assertDirectoryDoesNotExist($root . '/var/cache/console');
        } finally {
            self::$bootstrapReads = 0;
            self::$foreignPresetReads = 0;
            ArtifactPipelineTestSupport::removeTree($root);
        }
    }

    public function testValidateUsesOneResolutionAndPassesItsPlanToConfigKernelWithoutRepeatedDiscovery(): void
    {
        $facade = self::source('../../src/Ops/KernelOpsFacade.php');
        $validate = self::between($facade, 'public function validateConfig', 'public function debugConfig');
        $prepare = self::between($facade, 'private function prepareConfigOperation', 'private function successResult');
        $orchestrator = self::source('../../src/Module/ModuleResolutionOrchestrator.php');

        self::assertSame(1, \preg_match_all('/\$this->prepareConfigOperation\s*\(/', $validate));
        self::assertSame(1, \preg_match_all('/\$this->configKernel->compile\s*\(/', $validate));
        self::assertMatchesRegularExpression(
            '/\$prepared\s*=\s*\$this->prepareConfigOperation\(\s*'
            . 'input:\s*\$input\s*,\s*markPreset:\s*\$markPreset\s*,\s*'
            . 'forContainerComposition:\s*false\s*,?\s*\)\s*;/s',
            $validate,
        );
        self::assertStringContainsString(
            "modulePlan: \$prepared['moduleResolution']->plan()",
            $validate,
        );
        self::assertStringContainsString(
            "configSources: \$prepared['configSources']",
            $validate,
        );
        self::assertStringContainsString('explain: false', $validate);
        self::assertStringNotContainsString('moduleResolutionOrchestrator->', $validate);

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
        self::assertSame(
            1,
            \preg_match_all('/\$this->manifestReader->read\s*\(/', $orchestrator),
        );

        foreach (
            [
                'ManifestReaderInterface',
                'ComposerManifestReader',
                'ContainerProviderPlanResolver',
                'new ModuleResolution',
            ] as $forbidden
        ) {
            self::assertStringNotContainsString($forbidden, $validate);
            self::assertStringNotContainsString($forbidden, $prepare);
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
