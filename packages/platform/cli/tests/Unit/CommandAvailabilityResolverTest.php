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

namespace Coretsia\Platform\Cli\Tests\Unit;

use Coretsia\Contracts\Cli\Command\CommandInterface;
use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Cli\Input\InputInterface;
use Coretsia\Contracts\Cli\Output\OutputInterface;
use Coretsia\Foundation\Tag\TaggedService;
use Coretsia\Platform\Cli\Catalog\CommandAvailabilityResolver;
use Coretsia\Platform\Cli\Catalog\CommandDescriptor;
use Coretsia\Platform\Cli\Catalog\CommandTagSchema;
use Coretsia\Platform\Cli\Command\CacheVerifyCommand;
use Coretsia\Platform\Cli\Command\ConfigCompileCommand;
use Coretsia\Platform\Cli\Command\ConfigDebugCommand;
use Coretsia\Platform\Cli\Command\ConfigHashCommand;
use Coretsia\Platform\Cli\Command\ConfigValidateCommand;
use Coretsia\Platform\Cli\Command\DebugModulesCommand;
use Coretsia\Platform\Cli\Command\DoctorCommand;
use Coretsia\Platform\Cli\Exception\InvalidCommandTagMetaException;
use Coretsia\Platform\Cli\Tests\Integration\Support\ExternalOwnerCommand;
use Coretsia\Platform\Http\Console\MaintenanceStatusCommand;
use Coretsia\Platform\Routing\Console\RoutesCompileCommand;
use Coretsia\Platform\Worker\Console\WorkerStartCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CommandAvailabilityResolverTest extends TestCase
{
    private const array PROJECT_TARGETS = ['api', 'console', 'web', 'worker'];

    /**
     * @param class-string $command
     * @param list<string> $projectTargets
     * @param list<string> $enabledTargets
     * @param list<string>|null $expectedTargets
     */
    #[DataProvider('availabilityCases')]
    public function testProjectsStaticScopeUsingTrustedOrigin(
        string $command,
        array $projectTargets,
        string $kind,
        ?string $moduleId,
        array $enabledTargets,
        ?array $expectedTargets,
    ): void {
        $descriptor = self::descriptor($command);
        $context = $this->createMock(CommandAvailabilityContextInterface::class);
        $context->expects(self::once())->method('projectTargets')->willReturn($projectTargets);
        $context->expects(self::once())->method('originForService')->with($command)->willReturn(
            self::origin($kind, $moduleId, $enabledTargets),
        );

        self::assertNull($descriptor->owner());
        self::assertSame([], $descriptor->effectiveTargets());
        $available = new CommandAvailabilityResolver($context)->resolve($descriptor);

        if ($expectedTargets === null) {
            self::assertNull($available);

            return;
        }

        self::assertInstanceOf(CommandDescriptor::class, $available);
        self::assertSame($moduleId ?? 'application', $available->owner());
        self::assertSame($expectedTargets, $available->effectiveTargets());
        self::assertSame($descriptor->scope(), $available->scope());
        self::assertSame($descriptor->serviceId(), $available->serviceId());
        self::assertSame($descriptor->arguments(), $available->arguments());
        self::assertSame($descriptor->options(), $available->options());
        self::assertNull($descriptor->owner());
        self::assertSame([], $descriptor->effectiveTargets());
    }

    /** @return iterable<string, array{class-string, list<string>, string, string|null, list<string>, list<string>|null}> */
    public static function availabilityCases(): iterable
    {
        $all = self::PROJECT_TARGETS;
        yield 'routing-intersection' => [
            RoutesCompileCommand::class,
            $all,
            'contribution',
            'platform.routing',
            ['web', 'worker'],
            ['web'],
        ];
        yield 'routing-both' => [
            RoutesCompileCommand::class,
            $all,
            'contribution',
            'platform.routing',
            ['api', 'web'],
            ['api', 'web'],
        ];
        yield 'routing-only-worker' => [
            RoutesCompileCommand::class,
            $all,
            'contribution',
            'platform.routing',
            ['worker'],
            null,
        ];
        yield 'routing-only-console' => [
            RoutesCompileCommand::class,
            $all,
            'native',
            'platform.routing',
            ['console'],
            null,
        ];
        yield 'worker-fixed' => [
            WorkerStartCommand::class,
            $all,
            'contribution',
            'platform.worker',
            ['web', 'worker'],
            ['worker'],
        ];
        yield 'worker-inactive' => [
            WorkerStartCommand::class,
            ['console', 'web'],
            'contribution',
            'platform.worker',
            ['web'],
            null,
        ];
        yield 'worker-failed-plan' => [
            WorkerStartCommand::class,
            $all,
            'contribution',
            'platform.worker',
            ['web'],
            null,
        ];
        yield 'ordinary-project' => [
            AvailabilityProjectCommand::class,
            $all,
            'contribution',
            'test.owner',
            ['web'],
            [],
        ];
        yield 'native-project' => [AvailabilityProjectCommand::class, $all, 'native', 'test.owner', ['console'], []];
        yield 'installed-project-empty' => [
            MaintenanceStatusCommand::class,
            ['console'],
            'project-contribution',
            'platform.http',
            [],
            [],
        ];
        yield 'installed-project-enabled' => [
            MaintenanceStatusCommand::class,
            $all,
            'project-contribution',
            'platform.http',
            ['api', 'web'],
            [],
        ];
        yield 'application-project' => [AvailabilityProjectCommand::class, $all, 'application', null, ['console'], []];
        yield 'application-target' => [
            AvailabilityApplicationTargetCommand::class,
            $all,
            'application',
            null,
            ['console'],
            ['api', 'web'],
        ];
        yield 'application-inactive-target' => [
            AvailabilityApplicationTargetCommand::class,
            ['console', 'worker'],
            'application',
            null,
            ['console'],
            null,
        ];
        yield 'application-partial-target' => [
            AvailabilityApplicationTargetCommand::class,
            ['console', 'web'],
            'application',
            null,
            ['console'],
            ['web'],
        ];
        yield 'application-console' => [
            ExternalOwnerCommand::class,
            $all,
            'application',
            null,
            ['console'],
            ['console'],
        ];
        yield 'module-console' => [ExternalOwnerCommand::class, $all, 'native', 'test.owner', ['console'], ['console']];
        yield 'foreign-console-unavailable' => [
            ExternalOwnerCommand::class,
            $all,
            'contribution',
            'test.owner',
            ['web'],
            null,
        ];
        foreach (
            [
                DebugModulesCommand::class,
                ConfigValidateCommand::class,
                ConfigDebugCommand::class,
                ConfigCompileCommand::class,
                ConfigHashCommand::class,
                CacheVerifyCommand::class,
            ] as $command
        ) {
            // Worker is a project member even if its target-local ModulePlan
            // failed. Only Console is enabled for the protected CLI owner.
            yield $command::NAME . '-failed-project-target' => [
                $command,
                $all,
                'native',
                'platform.cli',
                ['console'],
                $all,
            ];
        }
        yield 'protected-kernel-ops-inactive-target' => [
            ConfigCompileCommand::class,
            ['console', 'web'],
            'native',
            'platform.cli',
            ['console'],
            ['console', 'web'],
        ];
        yield 'protected-project' => [DoctorCommand::class, $all, 'native', 'platform.cli', ['console'], []];
    }

    public function testHiddenPresentationDoesNotChangeInstalledProjectAvailability(): void
    {
        $context = $this->createStub(CommandAvailabilityContextInterface::class);
        $context->method('projectTargets')->willReturn(['console']);
        $context->method('originForService')->willReturn(self::origin('project-contribution', 'platform.http', []));
        $descriptor = self::descriptor(MaintenanceStatusCommand::class);
        $hidden = $descriptor->withCatalogView(summary: 'Hidden operation.', group: 'maintenance', hidden: true);

        $available = new CommandAvailabilityResolver($context)->resolve($hidden);

        self::assertInstanceOf(CommandDescriptor::class, $available);
        self::assertTrue($available->hidden());
        self::assertSame('Hidden operation.', $available->summary());
        self::assertSame('platform.http', $available->owner());
        self::assertSame([], $available->effectiveTargets());
        self::assertSame($descriptor->scope(), $available->scope());
    }

    /** @param class-string $command */
    #[DataProvider('invalidOrigins')]
    public function testRejectsInvalidOriginEvenForOtherwiseUnavailableCommands(
        string $command,
        array $projectTargets,
        ?array $origin,
        string $reason = 'command-meta-schema-invalid',
    ): void {
        $context = $this->createStub(CommandAvailabilityContextInterface::class);
        $context->method('projectTargets')->willReturn($projectTargets);
        $context->method('originForService')->willReturn($origin);

        $this->expectException(InvalidCommandTagMetaException::class);
        $this->expectExceptionMessage('CORETSIA_CLI_INVALID_COMMAND_META: ' . $reason);

        new CommandAvailabilityResolver($context)->resolve(self::descriptor($command));
    }

    /** @return iterable<string, array{class-string, array, array|null, 3?: string}> */
    public static function invalidOrigins(): iterable
    {
        $all = self::PROJECT_TARGETS;
        $origin = self::origin('contribution', 'platform.routing', ['web']);
        yield 'missing-origin' => [RoutesCompileCommand::class, $all, null];
        yield 'missing-origin-inactive-fixed-target' => [WorkerStartCommand::class, ['console', 'web'], null];
        foreach (\array_keys($origin) as $key) {
            yield 'missing-' . $key => [RoutesCompileCommand::class, $all, \array_diff_key($origin, [$key => true])];
        }
        yield 'extra-field' => [RoutesCompileCommand::class, $all, $origin + ['owner' => 'platform.routing']];
        yield 'unknown-kind' => [RoutesCompileCommand::class, $all, \array_replace($origin, ['kind' => 'external'])];
        yield 'invalid-module' => [
            RoutesCompileCommand::class,
            $all,
            \array_replace($origin, ['moduleId' => '/private/owner']),
        ];
        yield 'invalid-provider' => [
            RoutesCompileCommand::class,
            $all,
            \array_replace($origin, ['providerClass' => '/private/provider.php']),
        ];
        yield 'invalid-enabled-targets' => [
            RoutesCompileCommand::class,
            $all,
            \array_replace($origin, ['enabledTargets' => 'web']),
        ];
        yield 'unknown-target' => [
            RoutesCompileCommand::class,
            $all,
            \array_replace($origin, ['enabledTargets' => ['other']]),
        ];
        yield 'duplicate-target' => [
            RoutesCompileCommand::class,
            $all,
            \array_replace($origin, ['enabledTargets' => ['web', 'web']]),
        ];
        yield 'unordered-targets' => [
            RoutesCompileCommand::class,
            $all,
            \array_replace($origin, ['enabledTargets' => ['web', 'api']]),
        ];
        yield 'non-project-target' => [RoutesCompileCommand::class, ['console'], $origin];
        yield 'duplicate-project-targets' => [RoutesCompileCommand::class, ['console', 'console', 'web'], $origin];
        yield 'unknown-project-target' => [RoutesCompileCommand::class, ['console', 'other', 'web'], $origin];
        yield 'non-list-project-targets' => [RoutesCompileCommand::class, [1 => 'console', 2 => 'web'], $origin];
        yield 'missing-console-membership' => [RoutesCompileCommand::class, ['web'], $origin];
        yield 'unordered-project-targets' => [RoutesCompileCommand::class, ['web', 'console'], $origin];
        yield 'native-without-console' => [
            RoutesCompileCommand::class,
            $all,
            self::origin('native', 'platform.routing', ['web']),
        ];
        yield 'application-with-owner' => [
            RoutesCompileCommand::class,
            $all,
            self::origin('application', 'platform.routing', ['console']),
        ];
        yield 'application-with-fabricated-enablement' => [
            RoutesCompileCommand::class,
            $all,
            self::origin('application', null, ['console', 'web']),
        ];
        yield 'ordinary-project-cannot-acquire-installed-project-admission' => [
            AvailabilityProjectCommand::class,
            $all,
            self::origin('contribution', 'test.owner', []),
        ];
        yield 'ordinary-native-project-without-enablement' => [
            AvailabilityProjectCommand::class,
            $all,
            self::origin('native', 'test.owner', []),
        ];
        yield 'installed-project-target-scope-empty' => [
            RoutesCompileCommand::class,
            $all,
            self::origin('project-contribution', 'platform.routing', []),
        ];
        yield 'installed-project-target-scope' => [
            RoutesCompileCommand::class,
            $all,
            self::origin('project-contribution', 'platform.routing', ['web']),
        ];
        yield 'installed-project-console-scope-empty' => [
            ExternalOwnerCommand::class,
            $all,
            self::origin('project-contribution', 'test.owner', []),
        ];
        yield 'installed-project-console-scope' => [
            ExternalOwnerCommand::class,
            $all,
            self::origin('project-contribution', 'test.owner', ['console']),
        ];
        yield 'reserved-kernel-ops-foreign-origin' => [
            ConfigCompileCommand::class,
            $all,
            self::origin('contribution', 'platform.cli', ['web']),
            'command-name-reserved',
        ];
        yield 'reserved-kernel-ops-foreign-module' => [
            ConfigCompileCommand::class,
            $all,
            self::origin('native', 'test.owner', ['console']),
            'command-name-reserved',
        ];
    }

    /** @param class-string $command */
    private static function descriptor(string $command): CommandDescriptor
    {
        return new CommandTagSchema()->validate(new TaggedService(id: $command, meta: [
            'name' => $command::NAME,
            'summary' => $command::SUMMARY,
            'group' => $command::GROUP,
            'hidden' => $command::HIDDEN,
            'arguments' => $command::ARGUMENTS,
            'options' => $command::OPTIONS,
            'scope' => $command::SCOPE,
        ]));
    }

    /** @param list<string> $targets */
    private static function origin(string $kind, ?string $moduleId, array $targets): array
    {
        return [
            'kind' => $kind,
            'moduleId' => $moduleId,
            'providerClass' => 'Fixture\\Owner\\Provider',
            'enabledTargets' => $targets,
        ];
    }
}

/** General project operation whose origin is supplied independently. */
final class AvailabilityProjectCommand implements CommandInterface
{
    public const string NAME = 'application:project';
    public const string SUMMARY = 'Run an application project operation.';
    public const string GROUP = 'application';
    public const bool HIDDEN = false;
    public const array ARGUMENTS = [];
    public const array OPTIONS = [];
    public const array SCOPE = [
        'kind' => 'project',
        'targets' => [],
        'selector' => null,
    ];

    public function name(): string
    {
        return self::NAME;
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        throw new \LogicException('availability-must-not-execute-commands');
    }
}

/** Application-owned target operation using project membership. */
final class AvailabilityApplicationTargetCommand implements CommandInterface
{
    public const string NAME = 'application:target';
    public const string SUMMARY = 'Run an application target operation.';
    public const string GROUP = 'application';
    public const bool HIDDEN = false;
    public const array ARGUMENTS = [];
    public const array OPTIONS = [
        [
            'name' => 'app',
            'summary' => 'Application target.',
            'value' => 'required',
            'repeatable' => false,
        ],
    ];
    public const array SCOPE = [
        'kind' => 'target',
        'targets' => [
            ['app' => 'api'],
            ['app' => 'web'],
        ],
        'selector' => 'app',
    ];

    public function name(): string
    {
        return self::NAME;
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        throw new \LogicException('availability-must-not-execute-commands');
    }
}
