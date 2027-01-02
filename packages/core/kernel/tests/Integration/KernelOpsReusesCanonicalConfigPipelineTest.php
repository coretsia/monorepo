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

use PHPUnit\Framework\TestCase;

final class KernelOpsReusesCanonicalConfigPipelineTest extends TestCase
{
    public function testFacadeUsesOneCanonicalPreparationAndDelegatesPhaseBToConfigKernel(): void
    {
        $source = self::source();

        $prepareStart = \strpos($source, 'private function prepareConfigOperation');
        $successStart = \strpos($source, 'private function successResult');
        self::assertIsInt($prepareStart);
        self::assertIsInt($successStart);

        $prepare = \substr($source, $prepareStart, $successStart - $prepareStart);

        self::assertSame(1, \preg_match_all('/\$this->bootstrapSourceResolver->resolve\s*\(/', $prepare));
        self::assertSame(1, \preg_match_all('/\$this->bootstrapConfigResolver->resolve\s*\(/', $prepare));
        self::assertSame(1, \preg_match_all('/\$this->moduleResolutionOrchestrator->resolve\s*\(/', $prepare));
        self::assertSame(
            1,
            \preg_match_all('/\$this->moduleResolutionOrchestrator->resolveForContainerComposition\s*\(/', $prepare),
        );
        self::assertSame(1, \preg_match_all('/\$this->configSourceLocationBuilder->build\s*\(/', $prepare));

        self::assertMatchesRegularExpression(
            '/\$snapshot\s*=\s*\$this->bootstrapSourceResolver->resolve\(\s*'
            . '\$input\s*,\s*\$this->kernelConfig\s*,?\s*\)\s*;/s',
            $prepare,
        );
        self::assertMatchesRegularExpression(
            '/\$bootstrapConfig\s*=\s*\$this->bootstrapConfigResolver->resolve\(\s*'
            . '\$input\s*,\s*\$this->kernelConfig\s*,\s*\$snapshot\s*,?\s*\)\s*;/s',
            $prepare,
        );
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
        self::assertMatchesRegularExpression(
            '/\$configSources\s*=\s*\$this->configSourceLocationBuilder->build\(\s*'
            . '\$bootstrapConfig\s*,\s*\$moduleResolution\s*,?\s*\)\s*;/s',
            $prepare,
        );
        self::assertStringNotContainsString('ComposerPackageInstallPathResolver', $prepare);
        self::assertStringNotContainsString('require ', $prepare);
        self::assertStringNotContainsString('include ', $prepare);

        $executeStart = \strpos($source, 'private function execute(');
        self::assertIsInt($executeStart);

        $execute = \substr($source, $executeStart, $prepareStart - $executeStart);

        self::assertSame(1, \preg_match_all('/\$callback\s*\(/', $execute));
        self::assertSame(0, \preg_match_all('/\$this->prepareConfigOperation\s*\(/', $execute));
        self::assertSame(0, \preg_match_all('/\$this->configKernel->compile\s*\(/', $execute));

        foreach (
            [
                'validateConfig' => false,
                'debugConfig' => false,
                'hashConfig' => true,
            ] as $method => $forContainerComposition
        ) {
            $methodSource = self::publicMethodSource($source, $method);

            self::assertSame(1, \preg_match_all('/\$this->prepareConfigOperation\s*\(/', $methodSource));
            self::assertSame(1, \preg_match_all('/\$this->configKernel->compile\s*\(/', $methodSource));
            self::assertMatchesRegularExpression(
                '/\$prepared\s*=\s*\$this->prepareConfigOperation\(\s*'
                . 'input:\s*\$input\s*,\s*markPreset:\s*\$markPreset\s*,\s*'
                . 'forContainerComposition:\s*' . ($forContainerComposition ? 'true' : 'false')
                . '\s*,?\s*\)\s*;/s',
                $methodSource,
            );
            self::assertStringContainsString(
                "modulePlan: \$prepared['moduleResolution']->plan(),",
                $methodSource,
            );
            self::assertStringContainsString(
                "configSources: \$prepared['configSources'],",
                $methodSource,
            );

            foreach (
                [
                    '$this->bootstrapSourceResolver->',
                    '$this->bootstrapConfigResolver->',
                    '$this->moduleResolutionOrchestrator->',
                    '$this->configSourceLocationBuilder->',
                ] as $dependency
            ) {
                self::assertStringNotContainsString($dependency, $methodSource);
                self::assertStringNotContainsString($dependency, $execute);
            }

            self::assertStringNotContainsString('ConfigMerger', $methodSource);
            self::assertStringNotContainsString('ConfigValidator', $methodSource);
            self::assertStringNotContainsString('ConfigExplainer', $methodSource);
        }
    }

    public function testContainerCompositionReusesRequestedTargetResolutionAndSourceSnapshot(): void
    {
        $source = \file_get_contents(__DIR__ . '/../../src/Module/ModuleResolutionOrchestrator.php');
        self::assertIsString($source);

        $composition = self::publicMethodSource($source, 'resolveForContainerComposition');

        self::assertSame(2, \preg_match_all('/\$this->resolve\s*\(/', $composition));
        self::assertSame(1, \preg_match_all('/\$bootstrapConfigResolver->resolve\s*\(/', $composition));
        self::assertMatchesRegularExpression(
            '/if\s*\(\$bootstrapConfig->appTarget\(\)\s*!==\s*AppTarget::Console\)\s*\{\s*'
            . 'return \$this->resolve\(\$bootstrapConfig\);\s*}/s',
            $composition,
        );
        self::assertSame(
            1,
            \substr_count($composition, '$resolution = $this->resolve($bootstrapConfig);'),
        );
        self::assertSame(1, \preg_match_all('/\$this->resolveTargetLocal\s*\(/', $composition));
        self::assertStringContainsString(
            'AppTarget::Console->value => $resolution->plan(),',
            $composition,
        );
        self::assertMatchesRegularExpression(
            '/foreach\s*\(\$projectTargets\s+as\s+\$target\)\s*\{\s*'
            . 'if\s*\(\$target\s*===\s*AppTarget::Console->value\)\s*\{\s*continue;\s*}/s',
            $composition,
        );
        self::assertMatchesRegularExpression(
            '/\$targetBootstrapConfig\s*=\s*\$bootstrapConfigResolver->resolve\(\s*'
            . 'input:\s*\$targetInput\s*,\s*'
            . 'kernelConfig:\s*\$kernelConfig\s*,\s*'
            . 'snapshot:\s*\$snapshot\s*,?\s*\)/s',
            $composition,
        );
        self::assertStringContainsString('$manifest = $resolution->manifest();', $composition);
        self::assertMatchesRegularExpression(
            '/\$targetInput\s*=\s*new\s+BootstrapInput\s*\(\s*'
            . 'applicationRoot:\s*\$snapshot->applicationRoot\(\)\s*,\s*'
            . 'appTarget:\s*AppTarget::fromString\(\$target\)\s*,?\s*\)\s*;/s',
            $composition,
        );
        self::assertMatchesRegularExpression(
            '/\$targetResolution\s*=\s*\$this->resolveTargetLocal\s*\(\s*'
            . 'bootstrapConfig:\s*\$targetBootstrapConfig\s*,\s*'
            . 'manifest:\s*\$manifest\s*,?\s*\)\s*;/s',
            $composition,
        );
        self::assertStringNotContainsString('$this->bootstrapSourceResolver->', $composition);
    }

    private static function publicMethodSource(string $source, string $method): string
    {
        $from = \strpos($source, 'public function ' . $method);
        self::assertIsInt($from);
        $next = \strpos($source, "\n    public function ", $from + 10);

        return $next === false
            ? \substr($source, $from)
            : \substr($source, $from, $next - $from);
    }

    private static function source(): string
    {
        $source = \file_get_contents(__DIR__ . '/../../src/Ops/KernelOpsFacade.php');
        self::assertIsString($source);

        return $source;
    }
}
