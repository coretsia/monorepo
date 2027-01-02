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

namespace Coretsia\Platform\Cli\Tests\Integration;

use Coretsia\Contracts\Cli\Command\CommandInterface;
use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Cli\Input\InputInterface;
use Coretsia\Contracts\Cli\Output\OutputInterface;
use Coretsia\Contracts\Security\SensitiveDataRedactorInterface;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Tests\Integration\Support\CliIntegrationTestCase;
use Coretsia\Platform\Cli\Tests\Integration\Support\ExternalOwnerCommand;
use Coretsia\Platform\Cli\Tests\Integration\Support\ExternalPackageCliFixture;
use Coretsia\Platform\Cli\Tests\Integration\Support\TaggedCommandApplicationFixture;

final class ExternalTaggedCommandIsLazyDiscoveredTest extends CliIntegrationTestCase
{
    public function testCatalogListAndHelpNeverConstructExternalService(): void
    {
        $fixture = new ExternalPackageCliFixture();
        self::assertSame(ExternalOwnerCommand::NAME, $fixture->catalog->require(ExternalOwnerCommand::NAME)->name());
        self::assertSame(0, ExternalOwnerCommand::$constructed);
        $listing = $fixture->cli->run(['list', '--format=json']);
        self::assertSame(0, $listing['exit'], $listing['stderr']);
        self::assertContains(
            ExternalOwnerCommand::NAME,
            \array_column(
                TaggedCommandApplicationFixture::document(
                    $listing,
                )['data']['records'][0]['payload']['groups']['external'],
                'name',
            ),
        );
        self::assertSame(0, ExternalOwnerCommand::$constructed);
        self::assertSame(0, ExternalOwnerCommand::$executed);
        $help = $fixture->cli->run(['help', ExternalOwnerCommand::NAME, '--format=json']);
        self::assertSame(0, $help['exit'], $help['stderr']);
        self::assertSame(
            ExternalOwnerCommand::NAME,
            TaggedCommandApplicationFixture::document($help)['data']['records'][0]['payload']['name'],
        );
        self::assertSame(0, ExternalOwnerCommand::$constructed);
        self::assertSame(0, ExternalOwnerCommand::$executed);

        $dispatched = $fixture->cli->run([ExternalOwnerCommand::NAME, '--format=json']);
        self::assertSame(0, $dispatched['exit'], $dispatched['stderr']);
        self::assertSame(1, ExternalOwnerCommand::$constructed);
        self::assertSame(1, ExternalOwnerCommand::$executed);
    }

    public function testScopedApplicationCommandsRemainLazyThroughoutCatalogListHelpAndDispatch(): void
    {
        ExternalLazyCommand::$constructed = [];
        ExternalLazyCommand::$executed = [];

        $root = self::consumer();

        try {
            self::write(
                $root . '/config/app.php',
                "<?php return ['activeTargets' => ['web', 'api']];\n",
            );
            self::write(
                $root . '/apps/providers.php',
                '<?php return ' . \var_export([
                    'console' => [ExternalLazyCommandServiceProvider::class],
                ], true) . ';' . "\n",
            );

            $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));
            $catalog = $host->get(CommandCatalog::class);
            $availability = $host->get(CommandAvailabilityContextInterface::class);

            self::assertSame(['api', 'console', 'web'], $availability->projectTargets());
            self::assertSame(['api'], $catalog->require(ExternalLazyApiCommand::NAME)->effectiveTargets());
            self::assertSame(['web'], $catalog->require(ExternalLazyWebCommand::NAME)->effectiveTargets());
            self::assertNull($catalog->find(ExternalLazyWorkerCommand::NAME));

            foreach (
                [
                    ExternalLazyApiCommand::class,
                    ExternalLazyWebCommand::class,
                    ExternalLazyWorkerCommand::class,
                ] as $command
            ) {
                self::assertSame([
                    'kind' => 'application',
                    'moduleId' => null,
                    'providerClass' => ExternalLazyCommandServiceProvider::class,
                    'enabledTargets' => ['console'],
                ], $availability->originForService($command));
            }

            self::assertSame([], ExternalLazyCommand::$constructed);
            self::assertSame([], ExternalLazyCommand::$executed);

            $fixture = new TaggedCommandApplicationFixture(
                $catalog,
                $host,
                $host->get(SensitiveDataRedactorInterface::class),
                $availability,
            );

            $listing = $fixture->run(['list', '--format=json']);
            self::assertSame(0, $listing['exit'], $listing['stderr']);

            $groups = TaggedCommandApplicationFixture::document(
                $listing,
            )['data']['records'][0]['payload']['groups'];

            self::assertSame([
                ExternalLazyApiCommand::NAME,
                ExternalLazyWebCommand::NAME,
            ], \array_column($groups['external'], 'name'));

            self::assertSame([], ExternalLazyCommand::$constructed);
            self::assertSame([], ExternalLazyCommand::$executed);

            foreach ([ExternalLazyApiCommand::class, ExternalLazyWebCommand::class] as $command) {
                $help = $fixture->run(['help', $command::NAME, '--format=json']);

                self::assertSame(0, $help['exit'], $help['stderr']);
                self::assertSame(
                    $command::NAME,
                    TaggedCommandApplicationFixture::document($help)['data']['records'][0]['payload']['name'],
                );
                self::assertSame([], ExternalLazyCommand::$constructed);
                self::assertSame([], ExternalLazyCommand::$executed);
            }

            $dispatched = $fixture->run([ExternalLazyWebCommand::NAME, '--format=json']);

            self::assertSame(0, $dispatched['exit'], $dispatched['stderr']);
            self::assertSame([ExternalLazyWebCommand::class], ExternalLazyCommand::$constructed);
            self::assertSame([ExternalLazyWebCommand::class], ExternalLazyCommand::$executed);

            self::assertNoArtifacts($root);
            self::assertDirectoryDoesNotExist($root . '/var/cache/api');
            self::assertDirectoryDoesNotExist($root . '/var/cache/web');
            self::assertDirectoryDoesNotExist($root . '/var/cache/worker');
        } finally {
            ExternalLazyCommand::$constructed = [];
            ExternalLazyCommand::$executed = [];

            self::removeTree($root);
        }
    }
}

abstract class ExternalLazyCommand implements CommandInterface
{
    public const string SUMMARY = 'Exercise lazy external command discovery.';
    public const string GROUP = 'external';
    public const bool HIDDEN = false;
    public const array ARGUMENTS = [];
    public const array OPTIONS = [];

    /** @var list<class-string> */
    public static array $constructed = [];

    /** @var list<class-string> */
    public static array $executed = [];

    public function __construct()
    {
        self::$constructed[] = static::class;
    }

    public function name(): string
    {
        return static::NAME;
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        self::$executed[] = static::class;
        $output->json(['handled' => true]);

        return 0;
    }
}

final class ExternalLazyApiCommand extends ExternalLazyCommand
{
    public const string NAME = 'external:lazy-api';
    public const array SCOPE = [
        'kind' => 'target',
        'targets' => [['app' => 'api']],
        'selector' => null,
    ];
}

final class ExternalLazyWebCommand extends ExternalLazyCommand
{
    public const string NAME = 'external:lazy-web';
    public const array SCOPE = [
        'kind' => 'target',
        'targets' => [['app' => 'web']],
        'selector' => null,
    ];
}

final class ExternalLazyWorkerCommand extends ExternalLazyCommand
{
    public const string NAME = 'external:lazy-worker';
    public const array SCOPE = [
        'kind' => 'target',
        'targets' => [['app' => 'worker']],
        'selector' => null,
    ];
}

final class ExternalLazyCommandServiceProvider implements ContainerDefinitionProviderInterface
{
    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        foreach (
            [
                ExternalLazyApiCommand::class,
                ExternalLazyWebCommand::class,
                ExternalLazyWorkerCommand::class,
            ] as $command
        ) {
            $definitions
                ->classService($command, $command)
                ->tag(
                    ReservedTags::CLI_COMMAND,
                    $command,
                    meta: [
                        'name' => $command::NAME,
                        'summary' => $command::SUMMARY,
                        'group' => $command::GROUP,
                        'hidden' => $command::HIDDEN,
                        'arguments' => $command::ARGUMENTS,
                        'options' => $command::OPTIONS,
                        'scope' => $command::SCOPE,
                    ],
                );
        }
    }
}
