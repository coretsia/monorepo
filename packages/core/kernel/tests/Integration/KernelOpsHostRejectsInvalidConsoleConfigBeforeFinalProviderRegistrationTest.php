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

use Coretsia\Contracts\Config\ConfigValidationResult;
use Coretsia\Contracts\Config\ConfigValidationViolation;
use Coretsia\Contracts\Kernel\Ops\Exception\KernelOpsFailedException;
use Coretsia\Kernel\Config\Exception\ConfigInvalidException;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use PHPUnit\Framework\TestCase;

final class KernelOpsHostRejectsInvalidConsoleConfigBeforeFinalProviderRegistrationTest extends TestCase
{
    public function testFailedConsoleValidationPrecedesProviderPlanningAndFinalContainerBuild(): void
    {
        $validation = ConfigValidationResult::failure([
            new ConfigValidationViolation(
                root: 'kernel',
                path: 'fixture',
                reason: 'invalid',
                expected: 'map',
                actualType: 'string',
            ),
        ]);
        $exception = ConfigInvalidException::fromValidationResult($validation);

        self::assertSame(ConfigInvalidException::REASON_VALIDATION_FAILED, $exception->reason());
        self::assertSame(1, \count($exception->violations()));

        $source = self::source();

        self::assertSame(1, \substr_count($source, '$configKernel->compile('));
        self::assertStringNotContainsString('ConfigValidator', $source);
        self::assertMatchesRegularExpression(
            '/\$compiledConfig = \$configKernel->compile\(.*?\);\s*' .
            '\$validation = \$compiledConfig\[\'validation\'] \?\? null;.*?' .
            'if \(\$validation->isFailure\(\)\) \{\s*' .
            'throw ConfigInvalidException::fromValidationResult\(\$validation\);\s*}/s',
            $source,
        );

        self::assertMatchesRegularExpression(
            '/\$targetModuleResolution\s*=\s*\$target === AppTarget::Console\s*' .
            '\?\s*\$moduleResolutionOrchestrator->resolveForContainerComposition\(\s*' .
            'bootstrapConfig:\s*\$targetBootstrapConfig,\s*' .
            'snapshot:\s*\$targetSnapshot,\s*' .
            'bootstrapConfigResolver:\s*\$bootstrapConfigResolver,\s*' .
            'kernelConfig:\s*\$kernelConfig,\s*\)\s*' .
            ':\s*\$moduleResolutionOrchestrator->resolve\(\$targetBootstrapConfig\);/s',
            $source,
        );
        self::assertSame(1, \substr_count($source, '$providerPlanResolver->resolve('));
        self::assertMatchesRegularExpression(
            '/\$providerPlan\s*=\s*\$providerPlanResolver->resolve\(\s*' .
            '\$targetModuleResolution,\s*\$targetBootstrapConfig->applicationRoot\(\),\s*\);/s',
            $source,
        );
        self::assertSame(1, \substr_count($source, 'self::sourceProviders('));
        self::assertMatchesRegularExpression(
            '/\$sourceProviders\s*=\s*self::sourceProviders\(\s*' .
            '\$providerPlan,\s*\$completenessValidator,\s*\);/s',
            $source,
        );
        self::assertSame(2, \substr_count($source, '->registerProviders('));
        self::assertSame(1, \substr_count($source, '$seedBuilder->registerProviders($baselineProviders);'));
        self::assertSame(1, \substr_count($source, '$finalBuilder->registerProviders('));
        self::assertMatchesRegularExpression(
            '/\$finalBuilder->registerProviders\(\s*' .
            'providers:\s*\$sourceProviders,\s*' .
            'admitRegistrations:\s*static function \(array \$registrations\) use \(\s*' .
            '\$completenessValidator,\s*\$providerPlan,\s*\$target,\s*&\$serviceOrigins,\s*' .
            '\): void \{\s*' .
            '\$serviceOrigins = \$completenessValidator->validateProviderRegistrations\(\s*' .
            'providerPlan:\s*\$providerPlan,\s*' .
            'registrations:\s*\$registrations,\s*' .
            'console:\s*\$target === AppTarget::Console,\s*\);\s*},\s*\);/s',
            $source,
        );
        self::assertStringNotContainsString('apps/providers.php', $source);

        $baselineRegister = \strpos($source, '$seedBuilder->registerProviders($baselineProviders);');
        $compile = \strpos($source, '$compiledConfig = $configKernel->compile(');
        $validationCheck = \strpos($source, 'if ($validation->isFailure())');
        $conversion = \strpos($source, 'ConfigInvalidException::fromValidationResult($validation)');
        $providerPlan = \strpos($source, '$providerPlan = $providerPlanResolver->resolve(');
        $sourceProviders = \strpos($source, '$sourceProviders = self::sourceProviders(');
        $finalBuilder = \strpos($source, '$finalBuilder = new ContainerBuilder(');
        $finalRegister = \strpos($source, '$finalBuilder->registerProviders(');
        $registrationAdmission = \strpos(
            $source,
            '$serviceOrigins = $completenessValidator->validateProviderRegistrations(',
        );
        $finalBuild = \strpos($source, '$container = $finalBuilder->build()');

        foreach (
            [
                $baselineRegister,
                $compile,
                $validationCheck,
                $conversion,
                $providerPlan,
                $sourceProviders,
                $finalBuilder,
                $finalRegister,
                $registrationAdmission,
                $finalBuild,
            ] as $position
        ) {
            self::assertIsInt($position);
        }

        self::assertTrue($baselineRegister < $compile);
        self::assertTrue($compile < $validationCheck);
        self::assertTrue($validationCheck < $conversion);
        self::assertTrue($conversion < $providerPlan);
        self::assertTrue($providerPlan < $sourceProviders);
        self::assertTrue($sourceProviders < $finalBuilder);
        self::assertTrue($finalBuilder < $finalBuild);
        self::assertTrue($finalBuilder < $finalRegister);
        self::assertTrue($finalRegister < $registrationAdmission);
        self::assertTrue($registrationAdmission < $finalBuild);
    }

    public function testInvalidConsolePhaseBConfigActuallyFailsHostBoot(): void
    {
        $root = ArtifactPipelineTestSupport::temporaryRoot('kernel-ops-host-invalid-console-phase-b');
        $providerClass = __NAMESPACE__ . '\\InvalidConsolePhaseBApplicationProviderProbe';
        $autoloadAttempts = 0;
        $autoload = static function (string $class) use ($providerClass, &$autoloadAttempts): void {
            if ($class === $providerClass) {
                ++$autoloadAttempts;
            }
        };
        \spl_autoload_register($autoload, prepend: true);

        try {
            $declarationMarker = $root . '/provider-declaration-read';
            \mkdir($root . '/apps', 0777, true);
            self::assertIsInt(
                \file_put_contents(
                    $root . '/apps/providers.php',
                    '<?php \file_put_contents(' . \var_export($declarationMarker, true) . ', "read"); return '
                    . \var_export(['console' => [$providerClass]], true) . ';',
                ),
            );
            self::assertFalse(\class_exists($providerClass, false));

            ArtifactPipelineTestSupport::writePhpReturn(
                $root . '/config/kernel.php',
                [
                    'boot' => [
                        'default_debug' => 'invalid-not-bool',
                    ],
                ],
            );

            try {
                new KernelOpsHostBooter()->boot(
                    new KernelOpsHostInput($root),
                );

                self::fail('Expected invalid console Phase-B config to fail host boot.');
            } catch (KernelOpsFailedException $exception) {
                self::assertSame(
                    KernelOpsFailedException::REASON_HOST_BOOT_FAILED,
                    $exception->reason(),
                );
                self::assertNull($exception->getPrevious());
                self::assertSame('CORETSIA_KERNEL_OPS_FAILED: host-boot-failed', $exception->getMessage());
            }

            self::assertFileDoesNotExist($declarationMarker);
            self::assertSame(0, $autoloadAttempts);

            // With valid Phase B config the same declaration must reach provider admission.
            ArtifactPipelineTestSupport::writePhpReturn(
                $root . '/config/kernel.php',
                ['boot' => ['default_debug' => false]],
            );

            try {
                new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));

                self::fail('Expected the unavailable application provider to be rejected.');
            } catch (KernelOpsFailedException $exception) {
                self::assertSame(KernelOpsFailedException::REASON_PROVIDER_INVALID, $exception->reason());
                self::assertNull($exception->getPrevious());
            }

            self::assertSame('read', \file_get_contents($declarationMarker));
            self::assertSame(1, $autoloadAttempts);
        } finally {
            \spl_autoload_unregister($autoload);
            ArtifactPipelineTestSupport::removeTree($root);
        }
    }

    private static function source(): string
    {
        $source = \file_get_contents(__DIR__ . '/../../src/Ops/KernelOpsHostBooter.php');
        self::assertIsString($source);

        return $source;
    }
}
