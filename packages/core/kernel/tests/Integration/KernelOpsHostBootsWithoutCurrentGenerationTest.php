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
use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Kernel\Ops\KernelOpsFacade;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Platform\Cli\Application\CliApplication;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Output\ConsoleOutputWriter;
use Coretsia\Platform\Cli\Output\TerminalCapabilities;
use Coretsia\Platform\Routing\Console\RoutesCompileCommand;
use Coretsia\Platform\Routing\Provider\RoutingConsoleServiceProvider;
use PHPUnit\Framework\TestCase;

final class KernelOpsHostBootsWithoutCurrentGenerationTest extends TestCase
{
    public function testReturnedContainerResolvesSharedOpsFacadeWithoutRunningAnOperation(): void
    {
        $root = \sys_get_temp_dir()
            . '/coretsia-kernel-ops-host-no-current-'
            . \bin2hex(\random_bytes(8));

        \mkdir($root, 0777, true);

        try {
            $container = new KernelOpsHostBooter()->boot(
                new KernelOpsHostInput($root),
            );
            $afterBoot = self::tree($root);

            $interface = $container->get(KernelOpsInterface::class);
            $facade = $container->get(KernelOpsFacade::class);

            self::assertInstanceOf(KernelOpsInterface::class, $interface);
            self::assertInstanceOf(KernelOpsFacade::class, $facade);
            self::assertSame($facade, $interface);
            self::assertSame($interface, $container->get(KernelOpsInterface::class));
            self::assertSame($facade, $container->get(KernelOpsFacade::class));

            self::assertSame(
                $afterBoot,
                self::tree($root),
                'Resolving Kernel Ops bindings must not execute or publish an operation.',
            );

            $source = self::source();

            self::assertMatchesRegularExpression(
                '/KernelOpsInterface::class,\s*static function \(Container \$container\): KernelOpsInterface \{\s*' .
                '\$facade = \$container->get\(KernelOpsFacade::class\)/s',
                $source,
            );
            self::assertStringNotContainsString('ArtifactGenerationLocator', $source);
            self::assertStringNotContainsString('currentGeneration', $source);

            foreach (
                [
                    'validateConfig(',
                    'debugConfig(',
                    'compileConfig(',
                    'hashConfig(',
                    'verifyCache(',
                    'debugModules(',
                ] as $operationCall
            ) {
                self::assertStringNotContainsString($operationCall, $source);
            }
        } finally {
            self::removeTree($root);
        }
    }

    public function testConsoleDiscoveryDoesNotRequireCurrentGenerationOrForeignArtifacts(): void
    {
        $root = ArtifactPipelineTestSupport::temporaryRoot('kernel-ops-host-command-discovery');

        try {
            ArtifactPipelineTestSupport::writePhpReturn($root . '/config/app.php', [
                'activeTargets' => ['web'],
                'preset' => 'micro',
            ]);
            ArtifactPipelineTestSupport::writePhpReturn(
                $root . '/config/logging.php',
                ['driver' => 'null'],
            );

            $invalidCurrent = 'invalid-generation-marker';

            foreach (['api', 'web', 'worker'] as $target) {
                $artifactRoot = $root . '/var/cache/' . $target;

                self::assertTrue(\mkdir($artifactRoot, 0777, true));
                self::assertSame(
                    \strlen($invalidCurrent),
                    \file_put_contents($artifactRoot . '/current', $invalidCurrent),
                );
            }

            $before = self::tree($root);

            $container = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));
            $availability = $container->get(CommandAvailabilityContextInterface::class);
            $catalog = $container->get(CommandCatalog::class);
            $application = $container->get(CliApplication::class);

            self::assertInstanceOf(CommandAvailabilityContextInterface::class, $availability);
            self::assertInstanceOf(CommandCatalog::class, $catalog);
            self::assertInstanceOf(CliApplication::class, $application);
            self::assertSame(['console', 'web'], $availability->projectTargets());
            self::assertSame(
                [
                    'kind' => 'contribution',
                    'moduleId' => 'platform.routing',
                    'providerClass' => RoutingConsoleServiceProvider::class,
                    'enabledTargets' => ['web'],
                ],
                $availability->originForService(RoutesCompileCommand::class),
            );
            self::assertSame(
                ['web'],
                $catalog->require(RoutesCompileCommand::NAME)->effectiveTargets(),
            );

            foreach (
                [
                    ['coretsia', 'list', '--format=json'],
                    ['coretsia', 'help', RoutesCompileCommand::NAME, '--format=json'],
                ] as $argv
            ) {
                $stdout = \fopen('php://temp', 'w+');
                $stderr = \fopen('php://temp', 'w+');

                self::assertIsResource($stdout);
                self::assertIsResource($stderr);

                try {
                    self::assertSame(
                        0,
                        $application->run(
                            $argv,
                            new TerminalCapabilities(false, false),
                            new ConsoleOutputWriter($stdout, $stderr),
                        ),
                    );

                    \rewind($stdout);
                    \rewind($stderr);

                    self::assertSame('', \stream_get_contents($stderr));

                    $bytes = \stream_get_contents($stdout);

                    self::assertIsString($bytes);

                    $document = \json_decode($bytes, true, 512, \JSON_THROW_ON_ERROR);
                    $payload = $document['data']['records'][0]['payload'];

                    if ($argv[1] === 'list') {
                        $commands = \array_column($payload['groups']['routes'], null, 'name');

                        self::assertArrayHasKey(RoutesCompileCommand::NAME, $commands);

                        $command = $commands[RoutesCompileCommand::NAME];

                        self::assertSame('target', $command['scope']);
                        self::assertSame(['web'], $command['targets']);
                        self::assertSame('app', $command['selector']);
                        self::assertSame('platform.routing', $command['owner']);
                    } else {
                        self::assertSame(RoutesCompileCommand::NAME, $payload['name']);
                        self::assertSame('target', $payload['scope']);
                        self::assertSame(['web'], $payload['targets']);
                        self::assertSame('app', $payload['selector']);
                        self::assertSame('platform.routing', $payload['owner']);
                    }
                } finally {
                    \fclose($stdout);
                    \fclose($stderr);
                }

                self::assertSame($before, self::tree($root));
                self::assertDirectoryDoesNotExist($root . '/var/cache/console');

                foreach (['api', 'web', 'worker'] as $target) {
                    self::assertSame(
                        $invalidCurrent,
                        \file_get_contents($root . '/var/cache/' . $target . '/current'),
                    );
                }
            }
        } finally {
            self::removeTree($root);
        }
    }

    /**
     * @return list<string>
     */
    private static function tree(string $root): array
    {
        if (!\is_dir($root)) {
            return [];
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $root,
                \FilesystemIterator::SKIP_DOTS,
            ),
        );
        $paths = [];

        foreach ($iterator as $item) {
            $paths[] = \str_replace('\\', '/', \substr($item->getPathname(), \strlen($root) + 1));
        }

        \sort($paths, \SORT_STRING);

        return $paths;
    }

    private static function source(): string
    {
        $source = \file_get_contents(__DIR__ . '/../../src/Ops/KernelOpsHostBooter.php');

        self::assertIsString($source);

        return $source;
    }

    private static function removeTree(string $path): void
    {
        if (!\is_dir($path)) {
            return;
        }

        $items = \scandir($path);

        if (!\is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $itemPath = $path . '/' . $item;

            if (\is_dir($itemPath)) {
                self::removeTree($itemPath);
            } else {
                @\unlink($itemPath);
            }
        }

        @\rmdir($path);
    }
}
