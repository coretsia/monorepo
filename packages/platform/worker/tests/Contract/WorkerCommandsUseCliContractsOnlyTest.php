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

namespace Coretsia\Platform\Worker\Tests\Contract;

use Coretsia\Platform\Worker\Tests\Support\PackageTestCase;

final class WorkerCommandsUseCliContractsOnlyTest extends PackageTestCase
{
    public function testWorkerProvidersAndTargetResolutionDoNotDependOnPlatformCli(): void
    {
        foreach (
            [
                'src/Provider/WorkerServiceProvider.php',
                'src/Provider/WorkerConsoleServiceProvider.php',
                'src/Provider/WorkerLifecycleConsoleServiceProvider.php',
                'src/Provider/WorkerServiceFactory.php',
                'src/Console/WorkerCommandTargetResolver.php',
                'src/Internal/WorkerCommandTargetResolverInterface.php',
                'src/Internal/WorkerControlClientInterface.php',
            ] as $path
        ) {
            $source = self::source($path);

            self::assertDoesNotMatchRegularExpression(
                '~Coretsia\\\\+Platform\\\\+Cli\b~i',
                $source,
                $path,
            );
        }

        $manifest = \json_decode(
            self::source('composer.json'),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($manifest);
        self::assertArrayNotHasKey('coretsia/platform-cli', $manifest['require']);
        self::assertArrayNotHasKey('coretsia/platform-cli', $manifest['require-dev'] ?? []);
    }

    public function testCommandsUseOnlyContractsInputOutputAndNoRawSinks(): void
    {
        foreach (
            [
                'src/Console/WorkerStartCommand.php',
                'src/Console/WorkerStopCommand.php',
                'src/Console/WorkerStatusCommand.php',
                'src/Console/WorkerHealthCommand.php',
            ] as $path
        ) {
            $source = self::source($path);

            self::assertStringContainsString(
                'Coretsia\\Contracts\\Cli\\Command\\CommandInterface',
                $source,
            );

            \preg_match_all('/^use ([^;]+);\r?$/m', $source, $imports);
            self::assertSame(
                [
                    'Coretsia\\Contracts\\Cli\\Command\\CommandInterface',
                    'Coretsia\\Contracts\\Cli\\Input\\InputInterface',
                    'Coretsia\\Contracts\\Cli\\Output\\OutputInterface',
                ],
                \array_values(
                    \array_filter(
                        $imports[1],
                        static fn (string $import): bool => \str_starts_with(
                            $import,
                            'Coretsia\\Contracts\\Cli\\',
                        ),
                    ),
                ),
                $path,
            );
            self::assertStringContainsString(
                'Coretsia\\Contracts\\Cli\\Input\\InputInterface',
                $source,
            );
            self::assertStringContainsString(
                'Coretsia\\Contracts\\Cli\\Output\\OutputInterface',
                $source,
            );
            self::assertDoesNotMatchRegularExpression(
                '~Coretsia\\\\+Platform\\\\+Cli\b~i',
                $source,
                $path,
            );

            foreach (
                [
                    'echo ',
                    'print ',
                    'printf(',
                    'fwrite(',
                    'STDOUT',
                    'STDERR',
                    'error_log(',
                ] as $forbidden
            ) {
                self::assertStringNotContainsString($forbidden, $source);
            }
        }
    }
}
