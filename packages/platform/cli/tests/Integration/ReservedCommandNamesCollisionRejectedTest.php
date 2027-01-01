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

use Composer\InstalledVersions;
use Coretsia\Contracts\Cli\Command\CommandInterface;
use Coretsia\Contracts\Cli\Input\InputInterface;
use Coretsia\Contracts\Cli\Output\OutputInterface;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Platform\Cli\Application\CliApplication;
use Coretsia\Platform\Cli\Catalog\CommandAvailabilityResolver;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Catalog\CommandOverrides;
use Coretsia\Platform\Cli\Catalog\CommandTagSchema;
use Coretsia\Platform\Cli\Command\HelpCommand;
use Coretsia\Platform\Cli\Exception\InvalidCommandTagMetaException;
use Coretsia\Platform\Cli\Provider\CliServiceProvider;
use Coretsia\Platform\Cli\Tests\Integration\Support\CliIntegrationTestCase;
use Coretsia\Platform\Cli\Tests\Integration\Support\ReservedBoundaryHelpCommand;
use Coretsia\Platform\Cli\Tests\Integration\Support\ReservedBoundaryHelpServiceProvider;

final class ReservedCommandNamesCollisionRejectedTest extends CliIntegrationTestCase
{
    public function testExternalHelpTagFailsCatalogConstructionBeforeServiceResolution(): void
    {
        $root = self::consumer();
        try {
            ReservedBoundaryHelpCommand::$constructed = 0;
            $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));
            $registry = $host->get(TagRegistry::class);
            $registry->add(ReservedTags::CLI_COMMAND, ReservedBoundaryHelpCommand::class, meta: [
                'name' => ReservedBoundaryHelpCommand::NAME,
                'summary' => ReservedBoundaryHelpCommand::SUMMARY,
                'group' => ReservedBoundaryHelpCommand::GROUP,
                'hidden' => ReservedBoundaryHelpCommand::HIDDEN,
                'arguments' => ReservedBoundaryHelpCommand::ARGUMENTS,
                'options' => ReservedBoundaryHelpCommand::OPTIONS,
                'scope' => ReservedBoundaryHelpCommand::SCOPE,
            ]);
            try {
                $host->get(CliApplication::class);
                self::fail('An external help command must not replace the canonical built-in.');
            } catch (\Throwable $exception) {
                $previous = $exception;
                while ($previous !== null && !$previous instanceof InvalidCommandTagMetaException) {
                    $previous = $previous->getPrevious();
                }
                self::assertInstanceOf(InvalidCommandTagMetaException::class, $previous);
                self::assertSame(
                    InvalidCommandTagMetaException::REASON_NAME_COLLISION,
                    $previous->reason(),
                );
            }
            self::assertSame(0, ReservedBoundaryHelpCommand::$constructed);
            $builtIns = \array_filter(
                $registry->all(ReservedTags::CLI_COMMAND),
                static fn ($tag): bool => $tag->id() === HelpCommand::class,
            );
            self::assertCount(1, $builtIns);
        } finally {
            self::removeTree($root);
        }
    }

    public function testEnabledExternalHelpCollisionFailsAtTheHostBootstrapBoundary(): void
    {
        $root = self::consumer();
        try {
            self::installExternalReservedHelpFixture($root);
            $constructed = $root . '/external-help-constructed';

            self::assertExternalReservedHelpCollision($root, $constructed);

            $result = self::execute(
                $root . '/vendor/bin/coretsia',
                ['list'],
                environment: ['CORETSIA_TEST_RESERVED_HELP_CONSTRUCTED' => $constructed],
            );
            self::assertSafeFailure($result, 'CORETSIA_CLI_HOST_BOOT_FAILED: host-boot-failed');
            self::assertFileDoesNotExist($constructed);
            foreach (
                [
                    ReservedBoundaryHelpCommand::SUMMARY,
                    ReservedBoundaryHelpCommand::class,
                    'coretsia/test-cli-reserved',
                    $root,
                ] as $private
            ) {
                self::assertStringNotContainsString($private, $result['stderr']);
            }
            self::assertNoArtifacts($root);
        } finally {
            self::removeTree($root);
        }
    }

    public function testReservedNamesCannotBeClaimedThroughScopeOrForgedNativeOrigin(): void
    {
        ReservedBoundaryHelpCommand::$constructed = 0;

        foreach (
            [
                ReservedBoundaryHelpCommand::class,
                ReservedConsoleDoctorCommand::class,
                ReservedUnavailableListCommand::class,
            ] as $command
        ) {
            $registry = new TagRegistry();
            $registry->add(ReservedTags::CLI_COMMAND, $command, meta: self::metadata($command));

            $schema = new CommandTagSchema();
            $descriptor = $schema->validate($registry->all(ReservedTags::CLI_COMMAND)[0]);

            self::assertSame($command::NAME, $descriptor->name());
            self::assertSame($command::SCOPE['kind'], $descriptor->scope()->kind());

            foreach (
                [
                    ['platform.test-cli-reserved', ReservedBoundaryHelpServiceProvider::class],
                    ['platform.cli', CliServiceProvider::class],
                ] as [$owner, $provider]
            ) {
                $availability = new ConsoleCommandAvailabilityContext(
                    projectTargets: [
                        ['app' => 'console'],
                        ['app' => 'web'],
                    ],
                    serviceOrigins: [
                        [
                            'serviceId' => $command,
                            'kind' => 'native',
                            'moduleId' => $owner,
                            'providerClass' => $provider,
                            'enabledTargets' => [['app' => 'console']],
                        ],
                    ],
                );

                try {
                    new CommandCatalog(
                        $registry,
                        $schema,
                        new CommandOverrides(),
                        [],
                        CommandAvailabilityResolver::reservedBuiltInServiceIds(),
                        new CommandAvailabilityResolver($availability),
                    );
                } catch (InvalidCommandTagMetaException $exception) {
                    self::assertSame(InvalidCommandTagMetaException::ERROR_CODE, $exception->errorCode());
                    self::assertSame(InvalidCommandTagMetaException::REASON_RESERVED_NAME, $exception->reason());

                    continue;
                }

                self::fail('An external service must not claim a reserved command name.');
            }
        }

        self::assertSame(0, ReservedBoundaryHelpCommand::$constructed);
    }

    public function testCanonicalBuiltInServiceIdentityDoesNotAdmitExternalContributionOrigin(): void
    {
        $registry = new TagRegistry();
        $registry->add(
            ReservedTags::CLI_COMMAND,
            HelpCommand::class,
            meta: self::metadata(HelpCommand::class),
        );

        $availability = new ConsoleCommandAvailabilityContext(
            projectTargets: [
                ['app' => 'console'],
                ['app' => 'web'],
            ],
            serviceOrigins: [
                [
                    'serviceId' => HelpCommand::class,
                    'kind' => 'contribution',
                    'moduleId' => 'platform.cli',
                    'providerClass' => ReservedBoundaryHelpServiceProvider::class,
                    'enabledTargets' => [['app' => 'web']],
                ],
            ],
        );

        try {
            new CommandCatalog(
                $registry,
                new CommandTagSchema(),
                new CommandOverrides(),
                [],
                CommandAvailabilityResolver::reservedBuiltInServiceIds(),
                new CommandAvailabilityResolver($availability),
            );
        } catch (InvalidCommandTagMetaException $exception) {
            self::assertSame(InvalidCommandTagMetaException::ERROR_CODE, $exception->errorCode());
            self::assertSame(InvalidCommandTagMetaException::REASON_RESERVED_NAME, $exception->reason());

            return;
        }

        self::fail('A protected built-in identity must require its canonical native origin.');
    }

    /**
     * @param class-string $command
     * @return array<string, mixed>
     */
    private static function metadata(string $command): array
    {
        return [
            'name' => $command::NAME,
            'summary' => $command::SUMMARY,
            'group' => $command::GROUP,
            'hidden' => $command::HIDDEN,
            'arguments' => $command::ARGUMENTS,
            'options' => $command::OPTIONS,
            'scope' => $command::SCOPE,
        ];
    }

    private static function assertExternalReservedHelpCollision(
        string $root,
        string $constructed,
    ): void {
        $probe = $root . '/reserved-help-probe.php';

        self::write(
            $probe,
            <<<'PHP'
<?php

declare(strict_types=1);

use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Platform\Cli\Application\CliApplication;
use Coretsia\Platform\Cli\Exception\InvalidCommandTagMetaException;
use Coretsia\Platform\Cli\Tests\Integration\Support\ReservedBoundaryHelpCommand;
use Coretsia\Platform\Cli\Tests\Integration\Support\ReservedBoundaryHelpServiceProvider;

require __DIR__ . '/vendor/autoload.php';

$host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput(__DIR__));
$plan = $host->get(ModulePlan::class);
$availability = $host->get(CommandAvailabilityContextInterface::class);

if (
    !$plan->hasEnabledModule('platform.test-cli-reserved')
    || $availability->originForService(ReservedBoundaryHelpCommand::class) !== [
        'kind' => 'native',
        'moduleId' => 'platform.test-cli-reserved',
        'providerClass' => ReservedBoundaryHelpServiceProvider::class,
        'enabledTargets' => ['console'],
    ]
) {
    exit(2);
}

try {
    $host->get(CliApplication::class);
} catch (\Throwable $exception) {
    $previous = $exception;

    while ($previous !== null && !$previous instanceof InvalidCommandTagMetaException) {
        $previous = $previous->getPrevious();
    }

    if ($previous instanceof InvalidCommandTagMetaException) {
        \fwrite(STDOUT, $previous->errorCode() . ': ' . $previous->reason() . "\n");
        exit(0);
    }

    throw $exception;
}

exit(3);
PHP,
        );

        $result = self::execute(
            $probe,
            environment: ['CORETSIA_TEST_RESERVED_HELP_CONSTRUCTED' => $constructed],
        );

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame(
            InvalidCommandTagMetaException::ERROR_CODE
            . ': '
            . InvalidCommandTagMetaException::REASON_NAME_COLLISION
            . "\n",
            $result['stdout'],
        );
        self::assertFileDoesNotExist($constructed);
    }

    private static function installExternalReservedHelpFixture(string $root): void
    {
        $runtime = new \ReflectionClass(InstalledVersions::class);
        $runtimePath = $runtime->getFileName();
        self::assertIsString($runtimePath);
        $runtimeDirectory = \dirname($runtimePath);
        $installed = require $runtimeDirectory . '/installed.php';
        $installedJson = \json_decode(
            (string) \file_get_contents($runtimeDirectory . '/installed.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($installed);
        self::assertIsArray($installedJson);
        self::assertIsArray($installedJson['packages'] ?? null);

        $packageName = 'coretsia/test-cli-reserved';
        $packagePath = $root . '/vendor/coretsia/test-cli-reserved';
        $metadata = [
            'kind' => 'runtime',
            'moduleId' => 'platform.test-cli-reserved',
            'providers' => [
                ReservedBoundaryHelpServiceProvider::class,
            ],
            'requires' => [],
            'conflicts' => [],
        ];
        $installed['versions'][$packageName] = [
            'pretty_version' => '0.0.0',
            'version' => '0.0.0.0',
            'reference' => null,
            'type' => 'library',
            'install_path' => $packagePath,
            'aliases' => [],
            'dev_requirement' => false,
        ];
        $installedJson['packages'][] = [
            'name' => $packageName,
            'version' => '0.0.0',
            'type' => 'library',
            'extra' => ['coretsia' => $metadata],
            'dev_requirement' => false,
        ];
        \usort(
            $installedJson['packages'],
            static fn (array $a, array $b): int => \strcmp($a['name'], $b['name']),
        );

        self::write(
            $packagePath . '/composer.json',
            \json_encode([
                'name' => $packageName,
                'type' => 'library',
                'extra' => ['coretsia' => $metadata],
            ], JSON_THROW_ON_ERROR),
        );
        self::write($root . '/vendor/composer/InstalledVersions.php', (string) \file_get_contents($runtimePath));
        self::write(
            $root . '/vendor/composer/installed.php',
            '<?php return ' . \var_export($installed, true) . ';' . "\n",
        );
        self::write(
            $root . '/vendor/composer/installed.json',
            \json_encode($installedJson, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n",
        );

        $support = self::packageRoot() . '/tests/Integration/Support';
        self::write(
            $root . '/vendor/autoload.php',
            '<?php' . "\n"
            . 'require __DIR__ . \'/composer/InstalledVersions.php\';' . "\n"
            . '$loader = require ' . \var_export(self::repositoryRoot() . '/vendor/autoload.php', true) . ';' . "\n"
            . 'require ' . \var_export($support . '/ReservedBoundaryHelpCommand.php', true) . ';' . "\n"
            . 'require ' . \var_export($support . '/ReservedBoundaryHelpServiceProvider.php', true) . ';' . "\n"
            . 'return $loader;' . "\n",
        );
        self::write(
            $root . '/config/app.php',
            '<?php return ' . \var_export([
                'moduleOverrides' => [
                    'console' => ['include' => ['platform.test-cli-reserved'], 'exclude' => []],
                ],
            ], true) . ';' . "\n",
        );
    }
}

abstract class ReservedScopedExternalCommand implements CommandInterface
{
    public const string SUMMARY = 'External reserved command candidate.';
    public const string GROUP = 'external';
    public const bool HIDDEN = false;
    public const array ARGUMENTS = [];
    public const array OPTIONS = [];

    public function __construct()
    {
        throw new \LogicException('Reserved external command must not be constructed.');
    }

    public function name(): string
    {
        return static::NAME;
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        throw new \LogicException('Reserved external command must not execute.');
    }
}

final class ReservedConsoleDoctorCommand extends ReservedScopedExternalCommand
{
    public const string NAME = 'doctor';
    public const array SCOPE = [
        'kind' => 'console',
        'targets' => [['app' => 'console']],
        'selector' => null,
    ];
}

final class ReservedUnavailableListCommand extends ReservedScopedExternalCommand
{
    public const string NAME = 'list';
    public const array SCOPE = [
        'kind' => 'target',
        'targets' => [['app' => 'worker']],
        'selector' => null,
    ];
}
