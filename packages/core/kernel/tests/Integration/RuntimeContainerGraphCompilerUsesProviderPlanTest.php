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
use Coretsia\Contracts\Module\ModuleDescriptor;
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Contracts\Module\ModuleManifest;
use Coretsia\Foundation\Clock\SystemClock;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Provider\FoundationServiceProvider;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Kernel\Container\ContainerGraphCompletenessValidator;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModulePlanEntry;
use Coretsia\Kernel\Module\ModuleResolution;
use Coretsia\Kernel\Tests\Fixtures\ContainerDefinitionFixtureClock;
use Coretsia\Kernel\Tests\Fixtures\ContainerDefinitionFixtureService;
use Coretsia\Kernel\Tests\Fixtures\ContainerDefinitionProviderFixture;
use Fixture\RuntimeGraphProviderPlan\EnabledCommand;
use Fixture\RuntimeGraphProviderPlan\InstalledProjectCommand;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

final class RuntimeContainerGraphCompilerUsesProviderPlanTest extends TestCase
{
    private string $applicationRoot;

    protected function setUp(): void
    {
        $this->applicationRoot = ArtifactPipelineTestSupport::temporaryRoot('runtime-graph-provider-plan');
    }

    protected function tearDown(): void
    {
        ArtifactPipelineTestSupport::removeTree($this->applicationRoot);
    }

    public function testUsesDeclaredProviderPlanOrderWithoutResortingProviders(): void
    {
        $compiler = ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this);
        $compiledConfig = ArtifactPipelineTestSupport::defaultConfig();

        self::assertFileDoesNotExist($this->applicationRoot . '/apps/providers.php');

        $foundationThenFixture = $compiler->compile(
            moduleResolution: ArtifactPipelineTestSupport::moduleResolution([
                FoundationServiceProvider::class,
                ContainerDefinitionProviderFixture::class,
            ]),
            compiledConfig: $compiledConfig,
            applicationRoot: $this->applicationRoot,
        )->toArray();

        self::assertArrayHasKey(
            ContainerDefinitionFixtureService::class,
            $foundationThenFixture['services'],
        );
        self::assertSame(
            ContainerDefinitionFixtureClock::class,
            $foundationThenFixture['aliases'][ClockInterface::class] ?? null,
            'The later fixture provider must override the earlier Foundation alias.',
        );

        $fixtureThenFoundation = $compiler->compile(
            moduleResolution: ArtifactPipelineTestSupport::moduleResolution([
                ContainerDefinitionProviderFixture::class,
                FoundationServiceProvider::class,
            ]),
            compiledConfig: $compiledConfig,
            applicationRoot: $this->applicationRoot,
        )->toArray();

        self::assertSame(
            SystemClock::class,
            $fixtureThenFoundation['aliases'][ClockInterface::class] ?? null,
            'The later Foundation provider must override the earlier fixture alias.',
        );
    }

    public function testCompilesEligibleConsoleContributionsInProviderPlanOrderWithoutForeignRuntimeActivation(): void
    {
        RuntimeGraphProviderExecutionFixture::$defined = [];
        $descriptors = [];
        $entries = [];

        foreach (
            [
                'platform.zulu' => [
                    'consoleProviders' => [
                        [
                            'providerClass' => RuntimeGraphInstalledProjectProviderFixture::class,
                            'availability' => 'installed-project',
                        ],
                    ],
                ],
                'platform.unavailable' => [
                    'consoleProviders' => [
                        [
                            'providerClass' => RuntimeGraphForeignRuntimeProviderFixture::class,
                            'availability' => 'enabled',
                        ],
                    ],
                ],
                'platform.alpha' => [
                    'providers' => [RuntimeGraphForeignRuntimeProviderFixture::class],
                    'consoleProviders' => [
                        [
                            'providerClass' => RuntimeGraphEnabledContributionProviderFixture::class,
                            'availability' => 'enabled',
                        ],
                    ],
                ],
                'core.kernel' => [
                    'providers' => [RuntimeGraphNativeConsoleProviderFixture::class],
                ],
            ] as $moduleId => $metadata
        ) {
            $id = ModuleId::fromString($moduleId);
            $composerName = 'coretsia/' . \str_replace('.', '-', $moduleId);
            $descriptors[] = new ModuleDescriptor(
                id: $id,
                composerName: $composerName,
                packageKind: 'runtime',
                moduleClass: null,
                capabilities: [],
                metadata: $metadata,
            );
            $entries[$moduleId] = new ModulePlanEntry(
                moduleId: $id,
                composerName: $composerName,
            );
        }

        $console = new ModulePlan(
            app: 'console',
            enabled: [$entries['core.kernel']->moduleId()],
            excluded: [],
            topologicalOrder: [$entries['core.kernel']->moduleId()],
            modules: [$entries['core.kernel']],
        );
        $web = new ModulePlan(
            app: 'web',
            enabled: [$entries['platform.alpha']->moduleId()],
            excluded: [],
            topologicalOrder: [$entries['platform.alpha']->moduleId()],
            modules: [$entries['platform.alpha']],
        );
        $resolution = new ModuleResolution(
            manifest: new ModuleManifest($descriptors),
            plan: $console,
            projectTargets: ['web', 'console'],
            projectModulePlans: [
                'web' => $web,
                'console' => $console,
            ],
        );
        $originalPlan = $console->toArray();

        ArtifactPipelineTestSupport::writePhpReturn(
            $this->applicationRoot . '/apps/providers.php',
            [
                'web' => [RuntimeGraphForeignRuntimeProviderFixture::class],
                'console' => [RuntimeGraphConsoleApplicationProviderFixture::class],
            ],
        );

        $graph = ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this)->compile(
            moduleResolution: $resolution,
            compiledConfig: [],
            applicationRoot: $this->applicationRoot,
        )->toArray();

        $expectedProviders = [
            RuntimeGraphNativeConsoleProviderFixture::class,
            RuntimeGraphEnabledContributionProviderFixture::class,
            RuntimeGraphInstalledProjectProviderFixture::class,
            RuntimeGraphConsoleApplicationProviderFixture::class,
        ];

        self::assertSame($expectedProviders, RuntimeGraphProviderExecutionFixture::$defined);
        self::assertSame($originalPlan, $resolution->plan()->toArray());
        self::assertFalse($console->hasEnabledModule('platform.alpha'));
        self::assertFalse($console->hasEnabledModule('platform.zulu'));
        self::assertFalse($console->hasEnabledModule('platform.unavailable'));

        self::assertArrayHasKey(EnabledCommand::class, $graph['services']);
        self::assertArrayHasKey(InstalledProjectCommand::class, $graph['services']);
        self::assertSame(
            [['name' => 'fixture.console.native_value', 'type' => 'parameter']],
            $graph['services'][EnabledCommand::class]['arguments'],
        );
        self::assertSame(
            'effective-native-value',
            $graph['parameters']['fixture.console.native_value'],
        );
        self::assertSame(
            EnabledCommand::class,
            $graph['aliases']['fixture.console.selected-command'],
        );

        $tags = $graph['tags'][ReservedTags::CLI_COMMAND];

        self::assertSame(
            [EnabledCommand::class, InstalledProjectCommand::class],
            \array_column($tags, 'id'),
        );
        self::assertSame([0, 0], \array_column($tags, 'priority'));

        self::assertSame(
            ConsoleCommandAvailabilityContext::class,
            $graph['aliases'][CommandAvailabilityContextInterface::class],
        );
        self::assertSame(
            [['app' => 'console'], ['app' => 'web']],
            $graph['parameters'][ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROJECT_TARGETS],
        );

        $providerPlan = $graph['parameters'][ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROVIDER_PLAN];

        self::assertSame($expectedProviders, \array_column($providerPlan, 'providerClass'));
        self::assertSame(
            ['core.kernel', 'platform.alpha', 'platform.zulu', null],
            \array_column($providerPlan, 'moduleId'),
        );
        self::assertSame(
            ['native', 'contribution', 'project-contribution', 'application'],
            \array_column($providerPlan, 'kind'),
        );
        self::assertSame([0, 1, 2, 3], \array_column($providerPlan, 'moduleOrder'));
        self::assertSame([0, 0, 0, 0], \array_column($providerPlan, 'providerOrder'));
        self::assertSame(
            [
                [['app' => 'console']],
                [['app' => 'web']],
                [],
                [['app' => 'console']],
            ],
            \array_column($providerPlan, 'enabledTargets'),
        );

        $origins = $graph['parameters'][ContainerGraphCompletenessValidator::PARAM_CONSOLE_SERVICE_ORIGINS];

        self::assertSame(
            [EnabledCommand::class, InstalledProjectCommand::class],
            \array_column($origins, 'serviceId'),
        );
        self::assertSame(
            ['contribution', 'project-contribution'],
            \array_column($origins, 'kind'),
        );
        self::assertSame(
            ['platform.alpha', 'platform.zulu'],
            \array_column($origins, 'moduleId'),
        );
        self::assertSame(
            [
                RuntimeGraphEnabledContributionProviderFixture::class,
                RuntimeGraphInstalledProjectProviderFixture::class,
            ],
            \array_column($origins, 'providerClass'),
        );
        self::assertSame(
            [[['app' => 'web']], []],
            \array_column($origins, 'enabledTargets'),
        );
    }

    public function testUsesOnlyAuthoritativeApplicationProviderDeclarationsAndCompiledConfig(): void
    {
        $compiler = ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this);
        $resolution = ArtifactPipelineTestSupport::moduleResolution([
            FoundationServiceProvider::class,
        ]);
        $compiledConfig = ArtifactPipelineTestSupport::defaultConfig();
        $compiledConfig['custom']['container_fixture']['value'] = 'effective-config-value';

        self::assertFileDoesNotExist($this->applicationRoot . '/apps/providers.php');
        $moduleOnly = $compiler->compile(
            moduleResolution: $resolution,
            compiledConfig: $compiledConfig,
            applicationRoot: $this->applicationRoot,
        )->toArray();

        // Configuration data cannot introduce application provider declarations.
        $compiledConfig['apps'] = ['providers' => ['web' => [ContainerDefinitionProviderFixture::class]]];
        self::assertSame(
            $moduleOnly,
            $compiler->compile(
                moduleResolution: $resolution,
                compiledConfig: $compiledConfig,
                applicationRoot: $this->applicationRoot,
            )->toArray(),
        );
        self::assertArrayNotHasKey(ContainerDefinitionFixtureService::class, $moduleOnly['services']);
        self::assertSame(SystemClock::class, $moduleOnly['aliases'][ClockInterface::class]);

        foreach (['config/app.php', 'config/roots.php', 'apps/web/config/roots.php'] as $relativePath) {
            $path = $this->applicationRoot . '/' . $relativePath;
            if (!\is_dir(\dirname($path))) {
                \mkdir(\dirname($path), 0777, true);
            }
            self::assertIsInt(\file_put_contents($path, '<?php throw new \LogicException("unexpected-config-read");'));
        }

        ArtifactPipelineTestSupport::writePhpReturn(
            $this->applicationRoot . '/apps/providers.php',
            [
                'web' => [
                    ContainerDefinitionProviderFixture::class,
                    RuntimeGraphApplicationProviderFixture::class,
                ],
            ],
        );

        $graph = $compiler->compile(
            moduleResolution: $resolution,
            compiledConfig: $compiledConfig,
            applicationRoot: $this->applicationRoot,
        )->toArray();

        self::assertArrayHasKey(SystemClock::class, $graph['services']);
        self::assertArrayHasKey(ContainerDefinitionFixtureService::class, $graph['services']);
        self::assertSame(ContainerDefinitionFixtureClock::class, $graph['aliases'][ClockInterface::class]);
        self::assertSame(SystemClock::class, $graph['aliases']['fixture.module-clock']);
        self::assertSame(ContainerDefinitionFixtureService::class, $graph['aliases']['fixture.application-service']);
        self::assertSame(
            'effective-config-value',
            $graph['parameters'][ContainerDefinitionProviderFixture::PARAMETER_NAME],
        );
    }
}

final class RuntimeGraphApplicationProviderFixture implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $definitions
            ->alias('fixture.module-clock', SystemClock::class)
            ->alias('fixture.application-service', ContainerDefinitionFixtureService::class)
            ->requireService(SystemClock::class)
            ->requireService(ContainerDefinitionFixtureService::class);
    }
}

final class RuntimeGraphProviderExecutionFixture
{
    /** @var list<string> */
    public static array $defined = [];
}

final class RuntimeGraphNativeConsoleProviderFixture implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        RuntimeGraphProviderExecutionFixture::$defined[] = self::class;

        $definitions->parameter('fixture.console.native_value', 'effective-native-value');
    }
}

final class RuntimeGraphEnabledContributionProviderFixture implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        RuntimeGraphProviderExecutionFixture::$defined[] = self::class;

        RuntimeGraphConsoleCommandDefinitionFixture::register(
            $definitions,
            EnabledCommand::class,
            [ContainerValueReference::parameter('fixture.console.native_value')],
        );
    }
}

final class RuntimeGraphInstalledProjectProviderFixture implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        RuntimeGraphProviderExecutionFixture::$defined[] = self::class;

        RuntimeGraphConsoleCommandDefinitionFixture::register(
            $definitions,
            InstalledProjectCommand::class,
        );
    }
}

final class RuntimeGraphConsoleApplicationProviderFixture implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        RuntimeGraphProviderExecutionFixture::$defined[] = self::class;

        $definitions->alias('fixture.console.selected-command', EnabledCommand::class);
    }
}

final class RuntimeGraphForeignRuntimeProviderFixture implements ContainerDefinitionProviderInterface
{
    public function __construct()
    {
        throw new \LogicException('foreign-runtime-provider-must-not-be-instantiated');
    }

    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        throw new \LogicException('foreign-runtime-provider-must-not-be-executed');
    }
}

final class RuntimeGraphConsoleCommandDefinitionFixture
{
    /**
     * @param class-string<EnabledCommand|InstalledProjectCommand> $commandClass
     * @param list<mixed> $arguments
     */
    public static function register(
        ContainerDefinitionBuilder $definitions,
        string $commandClass,
        array $arguments = [],
    ): void {
        $definitions
            ->classService(
                id: $commandClass,
                class: $commandClass,
                arguments: $arguments,
            )
            ->tag(
                ReservedTags::CLI_COMMAND,
                $commandClass,
                priority: 0,
                meta: self::commandMeta($commandClass),
            );
    }

    /**
     * @param class-string<EnabledCommand|InstalledProjectCommand> $commandClass
     *
     * @return array<string, mixed>
     */
    private static function commandMeta(string $commandClass): array
    {
        return [
            'name' => $commandClass::NAME,
            'summary' => $commandClass::SUMMARY,
            'group' => $commandClass::GROUP,
            'hidden' => $commandClass::HIDDEN,
            'arguments' => $commandClass::ARGUMENTS,
            'options' => $commandClass::OPTIONS,
            'scope' => $commandClass::SCOPE,
        ];
    }
}

namespace Fixture\RuntimeGraphProviderPlan;

use Coretsia\Contracts\Cli\Command\CommandInterface;
use Coretsia\Contracts\Cli\Input\InputInterface;
use Coretsia\Contracts\Cli\Output\OutputInterface;

final readonly class EnabledCommand implements CommandInterface
{
    public const string NAME = 'fixture:enabled';
    public const string SUMMARY = 'Execute the enabled owner fixture command.';
    public const string GROUP = 'fixture';
    public const bool HIDDEN = false;
    public const array ARGUMENTS = [];
    public const array OPTIONS = [];
    public const array SCOPE = [
        'kind' => 'target',
        'targets' => [['app' => 'web']],
        'selector' => null,
    ];

    public function __construct(public string $value)
    {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        return 0;
    }
}

final class InstalledProjectCommand implements CommandInterface
{
    public const string NAME = 'fixture:installed-project';
    public const string SUMMARY = 'Execute the installed project fixture command.';
    public const string GROUP = 'fixture';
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
        return 0;
    }
}
