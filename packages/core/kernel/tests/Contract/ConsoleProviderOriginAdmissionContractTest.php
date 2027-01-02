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

namespace Coretsia\Kernel\Tests\Contract;

use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Kernel\Ops\Exception\KernelOpsFailedException;
use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Contracts\Module\ModuleDescriptor;
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Contracts\Module\ModuleManifest;
use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionSet;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException;
use Coretsia\Foundation\Container\Exception\ContainerException;
use Coretsia\Foundation\Container\ServiceProviderInterface;
use Coretsia\Foundation\Observability\Metrics\NoopMeter;
use Coretsia\Foundation\Observability\Tracing\NoopTracer;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TaggedService;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Boot\BootstrapConfig;
use Coretsia\Kernel\Container\ContainerCompiler;
use Coretsia\Kernel\Container\ContainerGraphCompletenessValidator;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Kernel\Container\Provider\ContainerProviderPlan;
use Coretsia\Kernel\Container\Provider\ContainerProviderPlanResolver;
use Coretsia\Kernel\Container\RuntimeContainerGraphCompiler;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModulePlanEntry;
use Coretsia\Kernel\Module\ModuleResolution;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Kernel\Tests\Support\ModeInfrastructureTestSupport;
use Fixture\ConsoleProviderOrigin\ApplicationCommand;
use Fixture\ConsoleProviderOrigin\ImportedCommand;
use Fixture\ConsoleProviderOrigin\NativeCommand;
use Fixture\ConsoleProviderOrigin\ProbeCommand;
use Fixture\ConsoleProviderOrigin\ProbeCommandBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

final class ConsoleProviderOriginAdmissionContractTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = ModeInfrastructureTestSupport::root();
        ProbeCommandBase::$constructed = 0;
    }

    protected function tearDown(): void
    {
        ModeInfrastructureTestSupport::remove($this->root);
    }

    public function testActualSourceHostDerivesOriginsForSourceOnlyNativeImportedAndApplicationCommands(): void
    {
        $this->writeSourceApplication(OriginAdmissionApplicationProvider::class);
        $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($this->root));
        $availability = $host->get(CommandAvailabilityContextInterface::class);
        $registry = $host->get(TagRegistry::class);

        self::assertInstanceOf(ConsoleCommandAvailabilityContext::class, $availability);
        self::assertSame($availability, $host->get(ConsoleCommandAvailabilityContext::class));
        self::assertSame(['console', 'web'], $availability->projectTargets());
        self::assertInstanceOf(TagRegistry::class, $registry);

        $cliProvider = 'Coretsia\\Platform\\Cli\\Provider\\CliServiceProvider';
        $expected = [
            'Coretsia\\Platform\\Cli\\Command\\ConfigCompileCommand' => self::origin(
                'native',
                'platform.cli',
                $cliProvider,
                ['console'],
            ),
            'Coretsia\\Platform\\Cli\\Command\\ListCommand' => self::origin(
                'native',
                'platform.cli',
                $cliProvider,
                ['console'],
            ),
            'Coretsia\\Platform\\Routing\\Console\\RoutesCompileCommand' => self::origin(
                'contribution',
                'platform.routing',
                'Coretsia\\Platform\\Routing\\Provider\\RoutingConsoleServiceProvider',
                ['web'],
            ),
            'Coretsia\\Platform\\Http\\Console\\MaintenanceStatusCommand' => self::origin(
                'project-contribution',
                'platform.http',
                'Coretsia\\Platform\\Http\\Provider\\HttpConsoleServiceProvider',
                ['web'],
            ),
            ApplicationCommand::class => self::origin(
                'application',
                null,
                OriginAdmissionApplicationProvider::class,
                ['console'],
            ),
        ];
        $tags = $registry->all(ReservedTags::CLI_COMMAND);
        $actualIds = \array_map(static fn (TaggedService $tag): string => $tag->id(), $tags);

        self::assertInstanceOf(Container::class, $host);
        foreach ($expected as $id => $origin) {
            self::assertContains($id, $actualIds);
            self::assertContains($id, $host->serviceIds());
            self::assertSame($origin, $availability->originForService($id));
        }

        foreach ($actualIds as $id) {
            self::assertNotNull($availability->originForService($id));
        }
        self::assertNull($availability->originForService(ProbeCommand::class));
        self::assertNull($availability->originForService(KernelOpsInterface::class));
        self::assertSame(0, ProbeCommandBase::$constructed);
        $catalog = $host->get('Coretsia\\Platform\\Cli\\Catalog\\CommandCatalog');
        self::assertSame(ApplicationCommand::class, $catalog->require(ApplicationCommand::NAME)->serviceId());
        self::assertSame(0, ProbeCommandBase::$constructed);
        self::assertDirectoryDoesNotExist($this->root . '/var/cache');
    }

    public function testForgedTagOriginCannotBecomeTrustedAndIsRejectedByCanonicalMetadataSchema(): void
    {
        $this->writeSourceApplication(OriginAdmissionSpoofProvider::class);
        $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($this->root));
        $availability = $host->get(CommandAvailabilityContextInterface::class);
        self::assertSame(
            self::origin('application', null, OriginAdmissionSpoofProvider::class, ['console']),
            $availability->originForService(ApplicationCommand::class),
        );

        $registry = $host->get(TagRegistry::class);
        $tag = null;
        foreach ($registry->all(ReservedTags::CLI_COMMAND) as $candidate) {
            if ($candidate->id() === ApplicationCommand::class) {
                $tag = $candidate;
            }
        }
        self::assertInstanceOf(TaggedService::class, $tag);
        self::assertSame('native', $tag->meta()['origin']);
        $schema = $host->get('Coretsia\\Platform\\Cli\\Catalog\\CommandTagSchema');

        try {
            $schema->validate($tag);
            self::fail('An untrusted origin field must not be accepted as command metadata.');
        } catch (\Coretsia\Platform\Cli\Exception\InvalidCommandTagMetaException $exception) {
            self::assertSame('command-meta-schema-invalid', $exception->reason());
        }

        self::assertSame(0, ProbeCommandBase::$constructed);
    }

    #[DataProvider('actualSourceHostReplacements')]
    public function testActualSourceHostRejectsCrossOriginReplacementBeforeCatalogConstruction(
        string $id,
        bool $alias,
    ): void {
        OriginAdmissionSourceReplacementProvider::$id = $id;
        OriginAdmissionSourceReplacementProvider::$alias = $alias;
        $this->writeSourceApplication(OriginAdmissionSourceReplacementProvider::class);

        try {
            new KernelOpsHostBooter()->boot(new KernelOpsHostInput($this->root));
            self::fail('The original command binding must not be replaceable by another provider.');
        } catch (KernelOpsFailedException $exception) {
            self::assertSame(KernelOpsFailedException::REASON_DEFINITION_INVALID, $exception->reason());
        }
        self::assertSame(0, ProbeCommandBase::$constructed);
    }

    public static function actualSourceHostReplacements(): iterable
    {
        yield 'declarative native command' => ['Coretsia\\Platform\\Cli\\Command\\ListCommand', false];
        yield 'declarative native command alias' => ['Coretsia\\Platform\\Cli\\Command\\ListCommand', true];
        yield 'source-only native command' => ['Coretsia\\Platform\\Cli\\Command\\ConfigCompileCommand', false];
        yield 'source-only native command alias' => ['Coretsia\\Platform\\Cli\\Command\\ConfigCompileCommand', true];
    }

    public function testCompilerUsesActualProviderPlanAndProviderLocalDescriptorOperations(): void
    {
        $resolution = $this->compiledResolution(
            [OriginAdmissionNativeProvider::class],
            [OriginAdmissionImportedProvider::class],
            [OriginAdmissionApplicationProvider::class],
        );
        $plan = new ContainerProviderPlanResolver()->resolve($resolution, $this->root);
        self::assertSame([
            OriginAdmissionNativeProvider::class,
            OriginAdmissionImportedProvider::class,
            OriginAdmissionApplicationProvider::class,
        ], $plan->providerClasses());

        $graph = $this->compiler()->compile($resolution, [], $this->root)->toArray();
        $parameters = $graph['parameters'];
        $expected = [
            self::originRecord(
                NativeCommand::class,
                'native',
                'platform.native',
                OriginAdmissionNativeProvider::class,
                ['console'],
            ),
            self::originRecord(
                ImportedCommand::class,
                'contribution',
                'platform.imported',
                OriginAdmissionImportedProvider::class,
                ['web'],
            ),
            self::originRecord(
                ApplicationCommand::class,
                'application',
                null,
                OriginAdmissionApplicationProvider::class,
                ['console'],
            ),
        ];

        self::assertSame(
            [['app' => 'console'], ['app' => 'web']],
            $parameters[ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROJECT_TARGETS]
        );
        self::assertSame(
            self::sortedRecords($expected),
            $parameters[ContainerGraphCompletenessValidator::PARAM_CONSOLE_SERVICE_ORIGINS],
        );
        self::assertSame(self::sortedRecords([
            self::entry('platform.native', OriginAdmissionNativeProvider::class, 0, 'native', [['app' => 'console']]),
            self::entry(
                'platform.imported',
                OriginAdmissionImportedProvider::class,
                1,
                'contribution',
                [['app' => 'web']],
            ),
            self::entry(null, OriginAdmissionApplicationProvider::class, 2, 'application', [['app' => 'console']]),
        ]), $parameters[ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROVIDER_PLAN]);
        self::assertSame(
            ConsoleCommandAvailabilityContext::class,
            $graph['aliases'][CommandAvailabilityContextInterface::class],
        );
        $availability = new ConsoleCommandAvailabilityContext(
            $parameters[ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROJECT_TARGETS],
            $parameters[ContainerGraphCompletenessValidator::PARAM_CONSOLE_SERVICE_ORIGINS],
        );

        foreach ($expected as $record) {
            $id = $record['serviceId'];
            $origin = $record;
            unset($origin['serviceId']);
            $origin['enabledTargets'] = \array_column($origin['enabledTargets'], 'app');
            self::assertArrayHasKey($id, $graph['services']);
            self::assertSame($origin, $availability->originForService($id));
        }
        self::assertSame(
            [ApplicationCommand::class, ImportedCommand::class, NativeCommand::class],
            \array_column($graph['tags'][ReservedTags::CLI_COMMAND], 'id'),
        );
        self::assertSame(0, ProbeCommandBase::$constructed);
    }

    #[DataProvider('crossOriginReplacements')]
    public function testRejectsCrossOriginCommandClaimsAndBindingReplacementBeforeDefinitionApplication(
        string $replacement,
    ): void {
        $first = new OriginAdmissionRegistrationProvider(
            definition: static function (ContainerDefinitionBuilder $definitions) use ($replacement): void {
                if ($replacement === 'tag-before-binding') {
                    $definitions->tag(
                        ReservedTags::CLI_COMMAND,
                        ProbeCommand::class,
                        meta: ProbeCommand::meta(),
                    );

                    return;
                }

                if ($replacement === 'alias-target') {
                    $definitions
                        ->classService('fixture.origin.destination', ProbeCommand::class)
                        ->alias(ProbeCommand::class, 'fixture.origin.destination')
                        ->tag(ReservedTags::CLI_COMMAND, ProbeCommand::class, meta: ProbeCommand::meta());

                    return;
                }
                ProbeCommand::define($definitions);
            },
        );
        $second = new OriginAdmissionSecondRegistrationProvider(
            definition: static function (ContainerDefinitionBuilder $definitions) use ($replacement): void {
                match ($replacement) {
                    'tag' => $definitions->tag(
                        ReservedTags::CLI_COMMAND,
                        ProbeCommand::class,
                        meta: ProbeCommand::meta(),
                    ),
                    'tag-before-binding' => $definitions
                        ->classService(ProbeCommand::class, ProbeCommand::class)
                        ->tag(ReservedTags::CLI_COMMAND, ProbeCommand::class, meta: ProbeCommand::meta()),
                    'class' => $definitions->classService(ProbeCommand::class, ProbeCommand::class, ['replacement']),
                    'alias' => $definitions
                        ->classService('fixture.origin.destination', ProbeCommand::class)
                        ->alias(ProbeCommand::class, 'fixture.origin.destination'),
                    'alias-target' => $definitions->classService(
                        'fixture.origin.destination',
                        ProbeCommand::class,
                        ['replacement'],
                    ),
                    'imperative' => null,
                };
            },
            imperative: $replacement === 'imperative'
                ? static function (ContainerBuilder $builder): void {
                    $builder->factory(
                        ProbeCommand::class,
                        static fn (Container $container): ProbeCommand => new ProbeCommand('replacement'),
                    );
                }
            : null,
        );

        $builder = new ContainerBuilder();

        $this->assertRejected(
            fn () => $this->capture($builder, [$first, $second], ['native', 'native']),
            ContainerDefinitionInvalidException::REASON_DEFINITION_INVALID,
        );

        // No declarative command tag was applied and no command was resolved.
        self::assertSame([], $builder->tagRegistry()->all(ReservedTags::CLI_COMMAND));
        self::assertSame(0, ProbeCommandBase::$constructed);
    }

    public static function crossOriginReplacements(): iterable
    {
        yield 'duplicate command tag' => ['tag'];
        yield 'duplicate command tag before its sole binding' => ['tag-before-binding'];
        yield 'definition replacement without repeated tag' => ['class'];
        yield 'alias replacement without repeated tag' => ['alias'];
        yield 'alias target replacement without repeated tag' => ['alias-target'];
        yield 'source-only binding replacement without repeated tag' => ['imperative'];
    }

    #[DataProvider('imperativeDuplicateClaimOrders')]
    public function testImperativeDuplicateTagClaimsAreCapturedBeforeRegistryDeduplicationCanHideThem(
        bool $bindFirst,
    ): void {
        $register = static function (ContainerBuilder $builder) use ($bindFirst): void {
            if ($bindFirst) {
                $builder->factory(
                    NativeCommand::class,
                    static fn (Container $container): NativeCommand => new NativeCommand(),
                );
            }
            $builder->tag(ReservedTags::CLI_COMMAND, NativeCommand::class, meta: NativeCommand::meta());
        };
        $second = static function (ContainerBuilder $builder) use ($bindFirst): void {
            if (!$bindFirst) {
                $builder->factory(
                    NativeCommand::class,
                    static fn (Container $container): NativeCommand => new NativeCommand(),
                );
            }
            $builder->tag(ReservedTags::CLI_COMMAND, NativeCommand::class, meta: NativeCommand::meta());
        };
        $providers = [
            new OriginAdmissionImperativeProvider($register),
            new OriginAdmissionSecondImperativeProvider($second),
        ];
        $registry = new TagRegistry();
        $builder = new ContainerBuilder(tagRegistry: $registry);

        $this->assertRejected(
            fn () => $this->capture(
                $builder,
                $providers,
                ['native', 'native'],
                static function (array $registrations) use ($bindFirst): void {
                    $binding = ['kind' => 'binding', 'id' => NativeCommand::class];
                    $tag = ['kind' => 'tag', 'tag' => ReservedTags::CLI_COMMAND, 'serviceId' => NativeCommand::class];

                    self::assertSame(
                        $bindFirst ? [$binding, $tag] : [$tag],
                        $registrations[0]['imperativeOperations'],
                    );
                    self::assertSame(
                        $bindFirst ? [$tag] : [$binding, $tag],
                        $registrations[1]['imperativeOperations'],
                    );
                },
            ),
            ContainerDefinitionInvalidException::REASON_DEFINITION_INVALID,
        );

        self::assertCount(1, $registry->all(ReservedTags::CLI_COMMAND));
        self::assertSame(0, ProbeCommandBase::$constructed);
    }

    public static function imperativeDuplicateClaimOrders(): iterable
    {
        yield 'sole binding before duplicate tag' => [true];
        yield 'sole binding after first tag claim' => [false];
    }

    #[DataProvider('observedRegistrationModes')]
    public function testDirectMutableRegistryAccessDuringObservedRegistrationIsRejected(bool $declarative): void
    {
        $register = static function (ContainerBuilder $builder): void {
            $builder->tagRegistry()->add(ReservedTags::CLI_COMMAND, ProbeCommand::class, meta: ProbeCommand::meta());
        };
        $provider = $declarative
            ? new OriginAdmissionRegistrationProvider(imperative: $register)
            : new OriginAdmissionImperativeProvider($register);
        $builder = new ContainerBuilder();
        $admitted = false;

        try {
            $builder->registerProviders([$provider], static function (array $registrations) use (&$admitted): void {
                $admitted = true;
            });
            self::fail('Mutable registry access must not bypass registration capture.');
        } catch (ContainerException $exception) {
            self::assertSame('container-provider-registration-capture-active', $exception->reason());
        }

        self::assertFalse($admitted);
        self::assertSame([], $builder->tagRegistry()->all(ReservedTags::CLI_COMMAND));
        $builder->tagRegistry()->add('fixture.probe', 'fixture.value');
        self::assertCount(1, $builder->tagRegistry()->all('fixture.probe'));
    }

    public static function observedRegistrationModes(): iterable
    {
        yield 'imperative-only provider' => [false];
        yield 'declarative provider' => [true];
    }

    public function testWithinOriginFirstWinsUnrelatedTagOrderingAndNonCommandOverridesRemainCanonical(): void
    {
        $first = new OriginAdmissionRegistrationProvider(
            definition: static function (ContainerDefinitionBuilder $definitions): void {
                ProbeCommand::define($definitions);
                $definitions
                    ->tag(ReservedTags::CLI_COMMAND, ProbeCommand::class, 20, ProbeCommand::meta())
                    ->classService('fixture.value', OriginAdmissionValue::class, ['first'])
                    ->classService('fixture.z', OriginAdmissionValue::class)
                    ->classService('fixture.a', OriginAdmissionValue::class)
                    ->classService('fixture.high', OriginAdmissionValue::class)
                    ->tag('fixture.probe', 'fixture.z', 10, ['value' => 'first'])
                    ->tag('fixture.probe', 'fixture.a', 10)
                    ->tag('fixture.probe', 'fixture.high', 30);
            },
        );
        $second = new OriginAdmissionSecondRegistrationProvider(
            definition: static function (ContainerDefinitionBuilder $definitions): void {
                $definitions
                    ->classService('fixture.value', OriginAdmissionValue::class, ['second'])
                    ->tag('fixture.probe', 'fixture.z', 50, ['value' => 'second']);
            },
        );
        $builder = new ContainerBuilder();
        $origins = $this->capture($builder, [$first, $second], ['native', 'application']);
        $container = $builder->build();
        $registry = $builder->tagRegistry();
        $commandTags = $registry->all(ReservedTags::CLI_COMMAND);
        self::assertCount(1, $commandTags);
        self::assertSame(0, $commandTags[0]->priority());
        self::assertSame([
            self::originRecord(ProbeCommand::class, 'native', 'platform.probe-0', $first::class, ['console']),
        ], $origins);
        $this->assertUnrelatedTagOrder($registry);
        self::assertSame('second', $container->get('fixture.value')->value);
        self::assertSame(0, ProbeCommandBase::$constructed);

        $standalone = new TagRegistry();
        $standalone->add('fixture.probe', 'fixture.z', 10, ['value' => 'first']);
        $standalone->add('fixture.probe', 'fixture.a', 10);
        $standalone->add('fixture.probe', 'fixture.high', 30);
        $standalone->add('fixture.probe', 'fixture.z', 50, ['value' => 'second']);
        $this->assertUnrelatedTagOrder($standalone);
        $standalone->add(ReservedTags::CLI_COMMAND, ProbeCommand::class, 0, ProbeCommand::meta());
        $standalone->add(ReservedTags::CLI_COMMAND, ProbeCommand::class, 20, ProbeCommand::meta());
        self::assertCount(1, $standalone->all(ReservedTags::CLI_COMMAND));
        self::assertSame(0, $standalone->all(ReservedTags::CLI_COMMAND)[0]->priority());
    }

    public function testImmediateAdmissionAndBatchCaptureRetainOnlyEachProviderLocalDeclarations(): void
    {
        $events = [];
        $admitted = [];
        $batch = [];
        $shared = null;
        $requirements = [
            ['fixture.a', 'fixture.a', 'fixture.shared'],
            ['fixture.shared', 'fixture.b', 'fixture.b'],
            [],
        ];
        $expectedRequired = [
            ['fixture.a', 'fixture.shared'],
            ['fixture.b', 'fixture.shared'],
            [],
        ];
        $ids = ['fixture.a', 'fixture.b', 'fixture.shared'];
        $providers = [];

        foreach ($requirements as $index => $required) {
            $providers[] = new OriginAdmissionRegistrationProvider(
                definition: static function (ContainerDefinitionBuilder $definitions) use (
                    $index,
                    $required,
                    $ids,
                    &$events,
                    &$shared,
                ): void {
                    $events[] = ['define', $index];
                    $definitions->classService($ids[$index], OriginAdmissionValue::class, [$ids[$index]]);
                    foreach ($required as $id) {
                        $definitions->requireService($id);
                    }
                    if ($index === 2) {
                        $shared = $definitions->build();
                    }
                },
                admit: static function (ContainerDefinitionSet $definitions, int $offset) use (
                    $index,
                    &$events,
                    &$admitted,
                ): void {
                    $events[] = ['admit', $index];
                    $admitted[] = [$definitions, $offset];
                    new ContainerGraphCompletenessValidator()->validateApplicationContribution($definitions, $offset);
                },
            );
        }

        $builder = new ContainerBuilder();
        $builder->registerProviders(
            $providers,
            static function (array $registrations) use (&$events, &$batch): void {
                $events[] = ['batch'];
                $batch = $registrations;
            },
        );

        self::assertSame([
            ['define', 0],
            ['admit', 0],
            ['define', 1],
            ['admit', 1],
            ['define', 2],
            ['admit', 2],
            ['batch'],
        ], $events);
        self::assertCount(3, $admitted);
        self::assertCount(3, $batch);
        $expectedOperations = [];

        foreach ($ids as $index => $id) {
            $expected = new ContainerDefinitionBuilder()
                ->classService($id, OriginAdmissionValue::class, [$id])
                ->build()
                ->toDescriptorStream();
            $expectedOperations = [...$expectedOperations, ...$expected];
            [$local, $offset] = $admitted[$index];
            self::assertSame(0, $offset);
            self::assertSame($expected, $local->toDescriptorStream());
            self::assertSame($expectedRequired[$index], $local->requiredServiceIds());
            self::assertSame($expected, $batch[$index]['definitions']->toDescriptorStream());
            self::assertSame($expectedRequired[$index], $batch[$index]['definitions']->requiredServiceIds());
            self::assertSame([], $batch[$index]['imperativeOperations']);
        }

        self::assertInstanceOf(ContainerDefinitionSet::class, $shared);
        self::assertSame($expectedOperations, $shared->toDescriptorStream());
        self::assertSame(['fixture.a', 'fixture.b', 'fixture.shared'], $shared->requiredServiceIds());
        $merged = ContainerDefinitionSet::merge(...\array_column($batch, 'definitions'));
        self::assertSame($shared->toDescriptorStream(), $merged->toDescriptorStream());
        self::assertSame($shared->requiredServiceIds(), $merged->requiredServiceIds());
        $container = $builder->build();
        foreach ($ids as $id) {
            self::assertSame($id, $container->get($id)->value);
        }
    }

    public function testSameOriginImperativeBindingCanBeReplacedByDeclarativeAlias(): void
    {
        $provider = new OriginAdmissionRegistrationProvider(
            definition: static function (ContainerDefinitionBuilder $definitions): void {
                $definitions
                    ->classService('fixture.origin.destination', ProbeCommand::class, ['declarative'])
                    ->alias(ProbeCommand::class, 'fixture.origin.destination')
                    ->tag(ReservedTags::CLI_COMMAND, ProbeCommand::class, meta: ProbeCommand::meta());
            },
            imperative: static function (ContainerBuilder $builder): void {
                $builder->factory(
                    ProbeCommand::class,
                    static fn (Container $container): ProbeCommand => new ProbeCommand('imperative'),
                );
            },
        );
        $builder = new ContainerBuilder();
        $origins = $this->capture($builder, [$provider], ['native']);
        self::assertSame([
            self::originRecord(ProbeCommand::class, 'native', 'platform.probe-0', $provider::class, ['console']),
        ], $origins);
        self::assertSame(0, ProbeCommandBase::$constructed);

        $container = $builder->build();
        $command = $container->get(ProbeCommand::class);
        self::assertSame('declarative', $command->value);
        self::assertSame($command, $container->get('fixture.origin.destination'));
        self::assertSame(1, ProbeCommandBase::$constructed);
    }

    public function testSameOriginDeclarativeServiceAndAliasCollisionIsStillRejected(): void
    {
        $provider = new OriginAdmissionRegistrationProvider(
            definition: static function (ContainerDefinitionBuilder $definitions): void {
                ProbeCommand::define($definitions);
                $definitions
                    ->classService('fixture.origin.destination', ProbeCommand::class)
                    ->alias(ProbeCommand::class, 'fixture.origin.destination');
            },
        );
        $this->assertRejected(
            fn () => $this->capture(new ContainerBuilder(), [$provider], ['native']),
            ContainerDefinitionInvalidException::REASON_DEFINITION_INVALID,
        );
    }

    #[DataProvider('imperativeDependencyWays')]
    public function testImportedCommandCannotDependExclusivelyOnImperativeBindings(string $way, string $reason): void
    {
        $native = new OriginAdmissionRegistrationProvider(
            definition: static function (ContainerDefinitionBuilder $definitions): void {
                $definitions->classService(
                    'fixture.origin.bridge',
                    OriginAdmissionValue::class,
                    [ContainerValueReference::service('fixture.origin.dependency')],
                );
            },
            imperative: static function (ContainerBuilder $builder): void {
                $builder->factory(
                    'fixture.origin.dependency',
                    static fn (Container $container): OriginAdmissionValue => new OriginAdmissionValue('source'),
                );
            },
        );
        $imported = new OriginAdmissionSecondRegistrationProvider(
            definition: static function (ContainerDefinitionBuilder $definitions) use ($way): void {
                if ($way === 'required') {
                    ImportedCommand::define($definitions);
                    $definitions->requireService('fixture.origin.dependency');

                    return;
                }
                ImportedCommand::define($definitions, [
                    ContainerValueReference::service(
                        $way === 'transitive' ? 'fixture.origin.bridge' : 'fixture.origin.dependency',
                    ),
                ]);
            },
        );
        $this->assertRejected(
            fn () => $this->capture(new ContainerBuilder(), [$native, $imported], ['native', 'contribution']),
            $reason,
        );
        self::assertSame(0, ProbeCommandBase::$constructed);
    }

    public static function imperativeDependencyWays(): iterable
    {
        yield 'required service' => ['required', ContainerDefinitionInvalidException::REASON_REQUIRED_SERVICE_INVALID];
        yield 'direct constructor reference' => [
            'direct',
            ContainerDefinitionInvalidException::REASON_REFERENCE_INVALID,
        ];
        yield 'transitive constructor reference' => [
            'transitive',
            ContainerDefinitionInvalidException::REASON_REFERENCE_INVALID,
        ];
    }

    public function testCanonicalRuntimeSeedReferencesAndDirectSourceOnlyCommandsRemainAdmitted(): void
    {
        $native = new OriginAdmissionRegistrationProvider(
            imperative: static function (ContainerBuilder $builder): void {
                $builder
                    ->factory(
                        NativeCommand::class,
                        static fn (Container $container): NativeCommand => new NativeCommand(),
                    )
                    ->tag(ReservedTags::CLI_COMMAND, NativeCommand::class, meta: NativeCommand::meta());
            },
        );
        $imported = new OriginAdmissionSecondRegistrationProvider(
            definition: static function (ContainerDefinitionBuilder $definitions): void {
                ImportedCommand::define($definitions, [ContainerValueReference::service(ContainerInterface::class)]);
                $definitions->requireService(ContainerInterface::class);
            },
        );
        $builder = new ContainerBuilder();
        $origins = $this->capture($builder, [$native, $imported], ['native', 'contribution']);
        self::assertSame([
            self::originRecord(NativeCommand::class, 'native', 'platform.probe-0', $native::class, ['console']),
            self::originRecord(ImportedCommand::class, 'contribution', 'platform.probe-1', $imported::class, ['web']),
        ], $origins);
        self::assertSame(0, ProbeCommandBase::$constructed);
        $container = $builder->build();
        self::assertInstanceOf(NativeCommand::class, $container->get(NativeCommand::class));
        self::assertSame($container, $container->get(ImportedCommand::class)->value);
    }

    #[DataProvider('imperativeCommandWays')]
    public function testDeclarativeCommandClaimsCannotRelyOnImperativeOnlyBindings(bool $alias, bool $repeat): void
    {
        $provider = new OriginAdmissionRegistrationProvider(
            definition: static function (ContainerDefinitionBuilder $definitions) use ($alias): void {
                if ($alias) {
                    $definitions->alias(ProbeCommand::class, 'fixture.origin.destination');
                }
                $definitions->tag(ReservedTags::CLI_COMMAND, ProbeCommand::class, meta: ProbeCommand::meta());
            },
            imperative: static function (ContainerBuilder $builder) use ($alias, $repeat): void {
                $builder->factory(
                    $alias ? 'fixture.origin.destination' : ProbeCommand::class,
                    static fn (Container $container): ProbeCommand => new ProbeCommand(),
                );
                if ($repeat) {
                    $builder->tag(ReservedTags::CLI_COMMAND, ProbeCommand::class, meta: ProbeCommand::meta());
                }
            },
        );
        $this->assertRejected(
            fn () => $this->capture(new ContainerBuilder(), [$provider], ['native']),
            ContainerDefinitionInvalidException::REASON_REFERENCE_INVALID,
        );
    }

    public static function imperativeCommandWays(): iterable
    {
        yield 'declarative tag' => [false, false];
        yield 'repeated imperative and declarative tag' => [false, true];
        yield 'declarative alias' => [true, false];
        yield 'declarative alias with repeated tag' => [true, true];
    }

    #[DataProvider('protectedAliasTargets')]
    public function testCommandAliasChainCannotReachRuntimeSeedOrHostOwnedIdentity(string $target): void
    {
        $provider = new OriginAdmissionRegistrationProvider(
            definition: static function (ContainerDefinitionBuilder $definitions) use ($target): void {
                $definitions
                    ->classService($target, ProbeCommand::class)
                    ->alias(ProbeCommand::class, 'fixture.origin.indirect')
                    ->alias('fixture.origin.indirect', $target)
                    ->tag(ReservedTags::CLI_COMMAND, ProbeCommand::class, meta: ProbeCommand::meta());
            },
        );
        $this->assertRejected(
            fn () => $this->capture(new ContainerBuilder(), [$provider], ['native']),
            ContainerDefinitionInvalidException::REASON_REFERENCE_INVALID,
        );
        self::assertSame(0, ProbeCommandBase::$constructed);
    }

    public static function protectedAliasTargets(): iterable
    {
        yield 'runtime seed' => [ConfigRepositoryInterface::class];
        yield 'module plan' => [ModulePlan::class];
        yield 'host bootstrap' => [BootstrapConfig::class];
        yield 'host kernel operations' => [KernelOpsInterface::class];
    }

    #[DataProvider('protectedAvailabilityReplacements')]
    public function testRejectsProtectedAvailabilityBindingAndParameterReplacement(string $id, string $way): void
    {
        $provider = new OriginAdmissionRegistrationProvider(
            definition: static function (ContainerDefinitionBuilder $definitions) use ($id, $way): void {
                match ($way) {
                    'class' => $definitions->classService($id, OriginAdmissionValue::class),
                    'alias' => $definitions
                        ->classService('fixture.origin.replacement', OriginAdmissionValue::class)
                        ->alias($id, 'fixture.origin.replacement'),
                    'parameter' => $definitions->parameter($id, []),
                    'imperative' => null,
                };
            },
            imperative: $way === 'imperative'
                ? static function (ContainerBuilder $builder) use ($id): void {
                    $builder->instance($id, new OriginAdmissionValue('replacement'));
                }
            : null,
        );
        $this->assertRejected(
            fn () => $this->capture(new ContainerBuilder(), [$provider], ['native']),
            ContainerDefinitionInvalidException::REASON_DEFINITION_INVALID,
        );
    }

    public static function protectedAvailabilityReplacements(): iterable
    {
        foreach ([CommandAvailabilityContextInterface::class, ConsoleCommandAvailabilityContext::class] as $id) {
            foreach (['class', 'alias', 'imperative'] as $way) {
                yield $id . ' ' . $way => [$id, $way];
            }
        }
        foreach (
            [
                ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROJECT_TARGETS,
                ContainerGraphCompletenessValidator::PARAM_CONSOLE_SERVICE_ORIGINS,
                ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROVIDER_PLAN,
            ] as $parameter
        ) {
            yield $parameter => [$parameter, 'parameter'];
        }
    }

    #[DataProvider('protectedAvailabilityTags')]
    public function testCompiledCompositionRejectsProtectedAvailabilityTagsInEachProviderTier(
        string $kind,
        string $id,
        string $tag,
    ): void {
        OriginAdmissionProtectedTagProvider::$serviceId = $id;
        OriginAdmissionProtectedTagProvider::$tag = $tag;
        $resolution = $this->compiledResolution(
            $kind === 'native' ? [OriginAdmissionProtectedTagProvider::class] : [],
            $kind === 'contribution' ? [OriginAdmissionProtectedTagProvider::class] : [],
            $kind === 'application' ? [OriginAdmissionProtectedTagProvider::class] : [],
        );

        $this->assertRejected(
            fn () => $this->compiler()->compile($resolution, [], $this->root),
            ContainerDefinitionInvalidException::REASON_REFERENCE_INVALID,
        );
    }

    public static function protectedAvailabilityTags(): iterable
    {
        foreach (['native', 'contribution', 'application'] as $kind) {
            foreach ([CommandAvailabilityContextInterface::class, ConsoleCommandAvailabilityContext::class] as $id) {
                foreach (['fixture.probe', ReservedTags::CLI_COMMAND] as $tag) {
                    yield $kind . ' ' . $id . ' ' . $tag => [$kind, $id, $tag];
                }
            }
        }
    }

    private function writeSourceApplication(string $provider): void
    {
        ModeInfrastructureTestSupport::write(
            $this->root . '/config/app.php',
            "<?php return ['preset' => 'micro', 'appEnv' => 'local', 'activeTargets' => ['web']];",
        );
        ModeInfrastructureTestSupport::write(
            $this->root . '/config/logging.php',
            "<?php return ['driver' => 'null'];",
        );
        ModeInfrastructureTestSupport::write(
            $this->root . '/apps/providers.php',
            '<?php return ' . \var_export(['console' => [$provider]], true) . ';',
        );
    }

    /**
     * @param list<ServiceProviderInterface> $providers
     * @param list<string> $kinds
     * @return list<array<string, mixed>>
     */
    private function capture(
        ContainerBuilder $builder,
        array $providers,
        array $kinds,
        ?\Closure $inspect = null,
    ): array {
        $entries = [];
        foreach ($providers as $index => $provider) {
            $kind = $kinds[$index];
            $entries[] = self::entry(
                $kind === 'application' ? null : 'platform.probe-' . $index,
                $provider::class,
                $index,
                $kind,
                $kind === 'contribution' ? ['web'] : ['console'],
            );
        }
        $plan = new ContainerProviderPlan($entries);
        $origins = [];
        $builder->registerProviders(
            $providers,
            static function (array $registrations) use ($plan, $inspect, &$origins): void {
                if ($inspect !== null) {
                    $inspect($registrations);
                }
                $origins = new ContainerGraphCompletenessValidator()->validateProviderRegistrations(
                    $plan,
                    $registrations,
                    console: true,
                );
            },
        );

        return $origins;
    }

    private function assertRejected(\Closure $operation, string $reason): void
    {
        try {
            $operation();
            self::fail('Provider registration must be rejected before command resolution.');
        } catch (ContainerDefinitionInvalidException $exception) {
            self::assertSame($reason, $exception->reason());
            self::assertSame(
                'CORETSIA_CONTAINER_DEFINITION_INVALID: container-definition-invalid',
                $exception->getMessage(),
            );
        }
    }

    private function assertUnrelatedTagOrder(TagRegistry $registry): void
    {
        $tags = $registry->all('fixture.probe');
        self::assertSame(
            ['fixture.high', 'fixture.a', 'fixture.z'],
            \array_map(
                static fn (TaggedService $tag): string => $tag->id(),
                $tags,
            )
        );
        self::assertSame(10, $tags[2]->priority());
        self::assertSame(['value' => 'first'], $tags[2]->meta());
    }

    /**
     * @param list<string> $targets
     * @return array<string, mixed>
     */
    private static function origin(string $kind, ?string $moduleId, string $provider, array $targets): array
    {
        return [
            'kind' => $kind,
            'moduleId' => $moduleId,
            'providerClass' => $provider,
            'enabledTargets' => $targets,
        ];
    }

    /**
     * @param list<string> $targets
     * @return array<string, mixed>
     */
    private static function originRecord(
        string $id,
        string $kind,
        ?string $moduleId,
        string $provider,
        array $targets,
    ): array {
        return [
            'serviceId' => $id,
            'kind' => $kind,
            'moduleId' => $moduleId,
            'providerClass' => $provider,
            'enabledTargets' => \array_map(static fn (string $app): array => ['app' => $app], $targets),
        ];
    }

    /** @param list<array<string, mixed>> $records */
    private static function sortedRecords(array $records): array
    {
        foreach ($records as &$record) {
            \ksort($record, \SORT_STRING);
        }
        unset($record);

        return $records;
    }

    /** @return array<string, mixed> */
    private static function entry(?string $moduleId, string $provider, int $order, string $kind, array $targets): array
    {
        return [
            'moduleId' => $moduleId,
            'providerClass' => $provider,
            'moduleOrder' => $order,
            'providerOrder' => 0,
            'kind' => $kind,
            'enabledTargets' => $targets,
        ];
    }

    /**
     * @param list<class-string<ContainerDefinitionProviderInterface>> $native
     * @param list<class-string<ContainerDefinitionProviderInterface>> $imported
     * @param list<class-string<ContainerDefinitionProviderInterface>> $application
     */
    private function compiledResolution(array $native, array $imported, array $application): ModuleResolution
    {
        $nativeId = ModuleId::fromString('platform.native');
        $importedId = ModuleId::fromString('platform.imported');
        $manifest = new ModuleManifest([
            new ModuleDescriptor(
                id: $nativeId,
                composerName: 'coretsia/platform-native',
                packageKind: 'runtime',
                moduleClass: null,
                capabilities: [],
                metadata: ['providers' => $native],
            ),
            new ModuleDescriptor(
                id: $importedId,
                composerName: 'coretsia/platform-imported',
                packageKind: 'runtime',
                moduleClass: null,
                capabilities: [],
                metadata: [
                    'consoleProviders' => \array_map(
                        static fn (string $provider): array => [
                            'providerClass' => $provider,
                            'availability' => 'enabled',
                        ],
                        $imported,
                    ),
                ],
            ),
        ]);
        $console = new ModulePlan(
            app: 'console',
            enabled: [$nativeId],
            excluded: [],
            topologicalOrder: [$nativeId],
            modules: [new ModulePlanEntry(moduleId: $nativeId, composerName: 'coretsia/platform-native')],
        );
        $web = new ModulePlan(
            app: 'web',
            enabled: [$importedId],
            excluded: [],
            topologicalOrder: [$importedId],
            modules: [new ModulePlanEntry(moduleId: $importedId, composerName: 'coretsia/platform-imported')],
        );
        ModeInfrastructureTestSupport::write(
            $this->root . '/apps/providers.php',
            '<?php return ' . \var_export(['console' => $application], true) . ';',
        );

        return new ModuleResolution(
            manifest: $manifest,
            plan: $console,
            projectTargets: ['console', 'web'],
            projectModulePlans: ['console' => $console, 'web' => $web],
        );
    }

    private function compiler(): RuntimeContainerGraphCompiler
    {
        return new RuntimeContainerGraphCompiler(
            providerPlanResolver: new ContainerProviderPlanResolver(),
            containerCompiler: new ContainerCompiler(
                new NoopTracer(),
                new NoopMeter(),
                new NullLogger(),
                new Stopwatch(),
            ),
            completenessValidator: new ContainerGraphCompletenessValidator(),
        );
    }
}

class OriginAdmissionRegistrationProvider implements ServiceProviderInterface, ContainerDefinitionProviderInterface
{
    public function __construct(
        private readonly ?\Closure $definition = null,
        private readonly ?\Closure $imperative = null,
        private readonly ?\Closure $admit = null,
    ) {
    }

    public function register(ContainerBuilder $builder): void
    {
        if ($this->imperative !== null) {
            ($this->imperative)($builder);
        }
        $builder->registerDefinitionProvider($this, $this->admit);
    }

    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        if ($this->definition !== null) {
            ($this->definition)($definitions);
        }
    }
}

final class OriginAdmissionSecondRegistrationProvider extends OriginAdmissionRegistrationProvider
{
}

class OriginAdmissionImperativeProvider implements ServiceProviderInterface
{
    public function __construct(private readonly \Closure $registration)
    {
    }

    public function register(ContainerBuilder $builder): void
    {
        ($this->registration)($builder);
    }
}

final class OriginAdmissionSecondImperativeProvider extends OriginAdmissionImperativeProvider
{
}

final readonly class OriginAdmissionValue
{
    public function __construct(public mixed $value = null)
    {
    }
}

final class OriginAdmissionNativeProvider implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        NativeCommand::define($definitions);
    }
}

final class OriginAdmissionImportedProvider implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        ImportedCommand::define($definitions);
    }
}

final class OriginAdmissionApplicationProvider implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        ApplicationCommand::define($definitions);
    }
}

final class OriginAdmissionSpoofProvider implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $definitions
            ->classService(ApplicationCommand::class, ApplicationCommand::class)
            ->tag(
                ReservedTags::CLI_COMMAND,
                ApplicationCommand::class,
                meta: [...ApplicationCommand::meta(), 'origin' => 'native'],
            );
    }
}

final class OriginAdmissionSourceReplacementProvider implements ContainerDefinitionProviderInterface
{
    public static string $id;
    public static bool $alias;

    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        if (self::$alias) {
            $definitions
                ->classService('fixture.origin.replacement', ProbeCommand::class)
                ->alias(self::$id, 'fixture.origin.replacement');

            return;
        }

        $definitions->classService(self::$id, ProbeCommand::class);
    }
}

final class OriginAdmissionProtectedTagProvider implements ContainerDefinitionProviderInterface
{
    public static string $serviceId;
    public static string $tag;

    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $definitions->tag(self::$tag, self::$serviceId);
    }
}

namespace Fixture\ConsoleProviderOrigin;

use Coretsia\Contracts\Cli\Command\CommandInterface;
use Coretsia\Contracts\Cli\Input\InputInterface;
use Coretsia\Contracts\Cli\Output\OutputInterface;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Tag\ReservedTags;

abstract class ProbeCommandBase implements CommandInterface
{
    public const string NAME = 'origin:base';
    public const string SUMMARY = 'Execute the origin admission fixture command.';
    public const string GROUP = 'origin';
    public const bool HIDDEN = false;
    public const array ARGUMENTS = [];
    public const array OPTIONS = [];
    public const array SCOPE = ['kind' => 'console', 'targets' => [['app' => 'console']], 'selector' => null];

    public static int $constructed = 0;

    public function __construct(public readonly mixed $value = null)
    {
        ++self::$constructed;
    }

    public function name(): string
    {
        return static::NAME;
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        return 0;
    }

    /** @return array<string, mixed> */
    public static function meta(): array
    {
        return [
            'name' => static::NAME,
            'summary' => static::SUMMARY,
            'group' => static::GROUP,
            'hidden' => static::HIDDEN,
            'arguments' => static::ARGUMENTS,
            'options' => static::OPTIONS,
            'scope' => static::SCOPE,
        ];
    }

    /** @param list<mixed> $arguments */
    public static function define(ContainerDefinitionBuilder $definitions, array $arguments = []): void
    {
        $definitions
            ->classService(static::class, static::class, $arguments)
            ->tag(ReservedTags::CLI_COMMAND, static::class, meta: static::meta());
    }
}

final class ProbeCommand extends ProbeCommandBase
{
    public const string NAME = 'origin:probe';
}

final class NativeCommand extends ProbeCommandBase
{
    public const string NAME = 'origin:native';
}

final class ImportedCommand extends ProbeCommandBase
{
    public const string NAME = 'origin:imported';
    public const array SCOPE = ['kind' => 'target', 'targets' => [['app' => 'web']], 'selector' => null];
}

final class ApplicationCommand extends ProbeCommandBase
{
    public const string NAME = 'origin:application';
}
