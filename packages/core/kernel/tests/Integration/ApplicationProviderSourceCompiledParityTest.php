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

use Coretsia\Contracts\Cli\Command\CommandInterface;
use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Cli\Input\InputInterface;
use Coretsia\Contracts\Cli\Output\OutputInterface;
use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Env\EnvRepositoryInterface;
use Coretsia\Contracts\Kernel\Ops\Exception\KernelOpsFailedException;
use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsRequest;
use Coretsia\Contracts\Module\ManifestReaderInterface;
use Coretsia\Contracts\Routing\RouteProviderInterface;
use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException;
use Coretsia\Foundation\Container\ServiceProviderInterface;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Artifacts\ArtifactEnvelopeFactory;
use Coretsia\Kernel\Artifacts\ArtifactWriter;
use Coretsia\Kernel\Artifacts\Builders\CompiledConfigBuilder;
use Coretsia\Kernel\Artifacts\Builders\CompiledContainerBuilder;
use Coretsia\Kernel\Artifacts\Builders\ModuleManifestBuilder;
use Coretsia\Kernel\Artifacts\Compiler\ArtifactCompiler;
use Coretsia\Kernel\Artifacts\Fingerprint\ConfigFingerprintInputBuilder;
use Coretsia\Kernel\Artifacts\Fingerprint\ContainerGraphFingerprintBucketBuilder;
use Coretsia\Kernel\Artifacts\Fingerprint\DeterministicFileLister;
use Coretsia\Kernel\Artifacts\Fingerprint\FingerprintCalculator;
use Coretsia\Kernel\Artifacts\Fingerprint\FingerprintExplainer;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationLocator;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationLock;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationManifestBuilder;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationManifestValidator;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationPathResolver;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationPublisher;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationValidator;
use Coretsia\Kernel\Artifacts\Operation\KernelArtifactOperation;
use Coretsia\Kernel\Artifacts\Paths\ArtifactPathResolver;
use Coretsia\Kernel\Artifacts\PayloadNormalizer;
use Coretsia\Kernel\Artifacts\Php\PhpArtifactReader;
use Coretsia\Kernel\Artifacts\Php\StablePhpArrayDumper;
use Coretsia\Kernel\Artifacts\Verifier\ArtifactSchemaValidator;
use Coretsia\Kernel\Artifacts\Verifier\CacheVerifier;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\ArtifactRuntimeBooter;
use Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver;
use Coretsia\Kernel\Boot\BootstrapConfig;
use Coretsia\Kernel\Boot\BootstrapConfigResolver;
use Coretsia\Kernel\Boot\BootstrapInput;
use Coretsia\Kernel\Boot\BootstrapOverridesLoader;
use Coretsia\Kernel\Boot\BootstrapSourceResolver;
use Coretsia\Kernel\Boot\DotenvLoader;
use Coretsia\Kernel\Boot\EnvRepositoryBuilder;
use Coretsia\Kernel\Config\ConfigKernel;
use Coretsia\Kernel\Config\ConfigMerger;
use Coretsia\Kernel\Config\ConfigRulesLoader;
use Coretsia\Kernel\Config\ConfigValidator;
use Coretsia\Kernel\Config\DirectiveProcessor;
use Coretsia\Kernel\Config\Explain\ConfigExplainer;
use Coretsia\Kernel\Config\Loaders\ApplicationConfigLoader;
use Coretsia\Kernel\Config\Loaders\EnvironmentOverlayLoader;
use Coretsia\Kernel\Config\Loaders\PackageDefaultsConfigLoader;
use Coretsia\Kernel\Config\Source\ComposerPackageInstallPathResolver;
use Coretsia\Kernel\Config\Source\ConfigSourceLocationBuilder;
use Coretsia\Kernel\Config\Validation\ConfigNamespaceGuard;
use Coretsia\Kernel\Container\CompiledContainerFactory;
use Coretsia\Kernel\Container\ContainerCompiler;
use Coretsia\Kernel\Container\ContainerGraphCompletenessValidator;
use Coretsia\Kernel\Container\Definition\DefinitionGraph;
use Coretsia\Kernel\Container\Exception\ContainerCompileFailedException;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Kernel\Container\Provider\ContainerProviderPlan;
use Coretsia\Kernel\Container\Provider\ContainerProviderPlanResolver;
use Coretsia\Kernel\Container\RuntimeContainerGraphCompiler;
use Coretsia\Kernel\Container\RuntimeContainerSeedIds;
use Coretsia\Kernel\Module\ComposerManifestReader;
use Coretsia\Kernel\Module\ModePresetLoaderFactory;
use Coretsia\Kernel\Module\ModePresetSchemaValidator;
use Coretsia\Kernel\Module\ModuleGraphResolver;
use Coretsia\Kernel\Module\ModuleIdSetNormalizer;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModulePlanResolver;
use Coretsia\Kernel\Module\ModuleResolution;
use Coretsia\Kernel\Module\ModuleResolutionOrchestrator;
use Coretsia\Kernel\Module\ModuleSelectionFactory;
use Coretsia\Kernel\Module\Preset\PresetNamespaceResolver;
use Coretsia\Kernel\Module\TopologicalSorter;
use Coretsia\Kernel\Ops\KernelOpsExecutionServices;
use Coretsia\Kernel\Ops\KernelOpsFacade;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Kernel\Ops\KernelOpsHostSeedConfigLoader;
use Coretsia\Kernel\Ops\KernelOpsSourceDefinitionProviderAdapter;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class ApplicationProviderSourceCompiledParityTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = ArtifactPipelineTestSupport::temporaryRoot('application-provider-parity');
        ParityApplicationRootFixture::$calls = [];
        ParityApplicationDualFixture::$registers = 0;
        ParityApplicationOperationFixture::$operation = null;
        ParityApplicationOperationFixture::$calls = 0;
        ParityApplicationLaterFixture::$calls = 0;
        ParityApplicationFailingLaterFixture::$calls = 0;
        ParityApplicationConstructorFixture::$classified = false;
        ParityApplicationModuleFixture::$calls = 0;
        ParityApplicationModuleFixture::$builderId = null;
        $excluded = [
            'platform.cli',
            'platform.http',
            'platform.http-app',
            'platform.logging',
            'platform.problem-details',
            'platform.routing',
        ];
        $overrides = [];
        foreach (['web', 'api', 'worker'] as $target) {
            $overrides[$target] = ['include' => [], 'exclude' => $excluded];
        }
        ArtifactPipelineTestSupport::writePhpReturn($this->root . '/config/app.php', [
            'preset' => 'micro',
            'moduleOverrides' => $overrides,
        ]);
        ArtifactPipelineTestSupport::writeRootConfig($this->root, ['fixture' => ['value' => 'base']]);
        ArtifactPipelineTestSupport::writePhpReturn(
            $this->root . '/apps/console/config/logging.php',
            ['driver' => 'null'],
        );
        foreach (['web', 'api', 'console'] as $target) {
            ArtifactPipelineTestSupport::writePhpReturn($this->root . '/apps/' . $target . '/config/roots.php', [
                'fixture' => ['value' => $target],
            ]);
        }
        self::assertIsInt(\file_put_contents($this->root . '/composer.json', "{\"name\":\"fixture/application\"}\n"));
    }

    protected function tearDown(): void
    {
        ParityApplicationOperationFixture::$operation = null;
        ArtifactPipelineTestSupport::removeTree($this->root);
        parent::tearDown();
    }

    public function testSourceAndCompiledCompositionShareTargetConfigurationAndCanonicalGraphIdentity(): void
    {
        $manifest = \file_get_contents($this->root . '/composer.json');
        self::assertIsString($manifest);
        $this->declare(
            [ParityApplicationRootFixture::class, ParityApplicationDualFixture::class],
            [ParityApplicationRootFixture::class],
        );
        $web = $this->boot(AppTarget::Web);
        self::assertSame(['root:web', 'dual:web'], ParityApplicationRootFixture::$calls);
        $this->assertBindings($web, 'dual-web', 10, 'root', 'web');
        self::assertTrue($web->get(ModulePlan::class)->hasExcludedModule('platform.http'));
        self::assertFalse($web->get(ModulePlan::class)->hasEnabledModule('platform.http'));
        $api = $this->boot(AppTarget::Api);
        $this->assertBindings($api, 'root-api', 10, 'root', 'api');
        self::assertSame(['root:web', 'dual:web', 'root:api'], ParityApplicationRootFixture::$calls);
        $resolution = self::resolution($web);
        $resolver = new ContainerProviderPlanResolver();
        $originalPlan = $resolver->resolve($resolution, $this->root)->entries();
        $graph = $this->graph($web, $resolution);
        self::assertSame(
            ['root:web', 'dual:web', 'root:api', 'root:web', 'dual:web'],
            ParityApplicationRootFixture::$calls,
        );
        $identity = ArtifactPipelineTestSupport::fingerprintForContainerGraph($this, $graph);
        $payload = $graph->toArray();
        self::assertSame(
            [
                'arguments' => [],
                'construction' => ['class' => ParityApplicationFactoryFixture::class],
                'id' => 'fixture.parity.factory',
                'shared' => true,
                'type' => 'class',
            ],
            $payload['services']['fixture.parity.factory'],
        );
        self::assertSame(
            [
                'arguments' => ['static-web'],
                'construction' => [
                    'factory' => [
                        'class' => ParityApplicationFactoryFixture::class,
                        'kind' => 'class-method',
                        'method' => 'create',
                    ],
                ],
                'id' => 'fixture.parity.static',
                'shared' => true,
                'type' => 'factory',
            ],
            $payload['services']['fixture.parity.static'],
        );
        self::assertSame(
            [
                'arguments' => ['method-web'],
                'construction' => [
                    'factory' => [
                        'kind' => 'service-method',
                        'method' => 'make',
                        'service' => 'fixture.parity.factory',
                    ],
                ],
                'id' => 'fixture.parity.method',
                'shared' => true,
                'type' => 'factory',
            ],
            $payload['services']['fixture.parity.method'],
        );
        self::assertSame(['dual-web'], $payload['services']['fixture.parity.value']['arguments']);
        self::assertSame('fixture.parity.value', $payload['aliases']['fixture.parity.alias']);
        self::assertArrayHasKey('fixture.parity.routes', $payload['services']);
        self::assertArrayHasKey('fixture.parity.seed', $payload['services']);
        self::assertArrayHasKey('fixture.parity.static', $payload['services']);
        self::assertArrayHasKey('fixture.parity.method', $payload['services']);
        $before = \count(ParityApplicationRootFixture::$calls);
        $apiCompile = $api->get(KernelOpsInterface::class)->compileConfig(new KernelOpsRequest('api'));
        self::assertSame('success', $apiCompile->outcome(), (string) $apiCompile->reason());
        self::assertSame(['root:api'], \array_slice(ParityApplicationRootFixture::$calls, $before));
        $apiInput = new ArtifactRuntimeInputResolver()->resolve(new BootstrapInput($this->root, AppTarget::Api));
        $apiCompiled = new ArtifactRuntimeBooter()->boot($apiInput);
        $this->assertBindings($apiCompiled, 'root-api', 10, 'root', 'api');
        self::assertSame(
            $api->get(ConfigRepositoryInterface::class)->all(),
            $apiCompiled->get(ConfigRepositoryInterface::class)->all(),
        );
        self::assertSame($api->get(ModulePlan::class)->toArray(), $apiCompiled->get(ModulePlan::class)->toArray());
        self::assertSame(['root:api'], \array_slice(ParityApplicationRootFixture::$calls, $before));
        $this->declare(
            [ParityApplicationRootFixture::class, ParityApplicationDualFixture::class],
            [ParityApplicationDualFixture::class],
        );
        self::assertSame($originalPlan, $resolver->resolve($resolution, $this->root)->entries());
        $equivalent = $this->graph($web, $resolution);
        self::assertSame($payload, $equivalent->toArray());
        self::assertSame($identity, ArtifactPipelineTestSupport::fingerprintForContainerGraph($this, $equivalent));
        $this->declare([ParityApplicationRootFixture::class, ParityApplicationEquivalentDualFixture::class], []);
        $equivalent = $this->graph($web, $resolution);
        self::assertSame($payload, $equivalent->toArray());
        self::assertSame($identity, ArtifactPipelineTestSupport::fingerprintForContainerGraph($this, $equivalent));
        $this->declare([ParityApplicationRootFixture::class, ParityApplicationDualFixture::class], []);
        $ops = $web->get(KernelOpsInterface::class);
        $request = new KernelOpsRequest('web');
        $before = \count(ParityApplicationRootFixture::$calls);
        $compile = $ops->compileConfig($request);
        self::assertSame('success', $compile->outcome(), (string) $compile->reason());
        self::assertSame(['root:web', 'dual:web'], \array_slice(ParityApplicationRootFixture::$calls, $before));
        $generationId = $compile->data()['generation_id'];
        $generation = ArtifactPipelineTestSupport::currentGeneration($this->root);
        $envelope = ArtifactPipelineTestSupport::readArtifactEnvelope($generation->containerPath());
        foreach (['services', 'aliases', 'parameters', 'tags'] as $key) {
            self::assertSame($payload[$key], $envelope['payload'][$key]);
        }
        $compiled = ArtifactPipelineTestSupport::runtimeContainerFromArtifacts($this->root);
        $this->assertBindings($compiled, 'dual-web', 10, 'root', 'web');
        self::assertSame(
            $web->get(ConfigRepositoryInterface::class)->all(),
            $compiled->get(ConfigRepositoryInterface::class)->all(),
        );
        self::assertSame($web->get(ModulePlan::class)->toArray(), $compiled->get(ModulePlan::class)->toArray());
        $before = \count(ParityApplicationRootFixture::$calls);
        $clean = $ops->verifyCache($request);
        self::assertSame('success', $clean->outcome());
        self::assertSame(['root:web', 'dual:web'], \array_slice(ParityApplicationRootFixture::$calls, $before));
        self::assertSame('clean', $clean->data()['state']);
        $this->declare([ParityApplicationDualFixture::class, ParityApplicationRootFixture::class], []);
        $before = \count(ParityApplicationRootFixture::$calls);
        $reversed = $this->boot(AppTarget::Web);
        self::assertSame(['dual:web', 'root:web'], \array_slice(ParityApplicationRootFixture::$calls, $before));
        $this->assertBindings($reversed, 'root-web', 20, 'dual', 'web');
        $changed = $this->graph($reversed, $resolution);
        self::assertNotSame($identity, ArtifactPipelineTestSupport::fingerprintForContainerGraph($this, $changed));
        $before = \count(ParityApplicationRootFixture::$calls);
        $hash = $ops->hashConfig($request);
        self::assertSame('success', $hash->outcome());
        self::assertSame(['dual:web', 'root:web'], \array_slice(ParityApplicationRootFixture::$calls, $before));
        self::assertNotSame($generationId, $hash->data()['generation_id']);
        $before = \count(ParityApplicationRootFixture::$calls);
        $verify = $ops->verifyCache($request);
        self::assertSame('success', $verify->outcome());
        self::assertSame(['dual:web', 'root:web'], \array_slice(ParityApplicationRootFixture::$calls, $before));
        self::assertSame('dirty', $verify->data()['state']);
        self::assertSame($generationId, $verify->data()['current_generation_id']);
        self::assertSame($hash->data()['generation_id'], $verify->data()['expected_generation_id']);
        $before = \count(ParityApplicationRootFixture::$calls);
        $recompile = $ops->compileConfig($request);
        self::assertSame('success', $recompile->outcome());
        self::assertSame(['dual:web', 'root:web'], \array_slice(ParityApplicationRootFixture::$calls, $before));
        self::assertSame($hash->data()['generation_id'], $recompile->data()['generation_id']);
        $this->assertBindings(
            ArtifactPipelineTestSupport::runtimeContainerFromArtifacts($this->root),
            'root-web',
            20,
            'dual',
            'web',
        );
        self::assertSame($manifest, \file_get_contents($this->root . '/composer.json'));
        self::assertSame(0, ParityApplicationDualFixture::$registers);
        $calls = ParityApplicationRootFixture::$calls;
        $GLOBALS['parityUnexpectedDeclarationReads'] = 0;
        try {
            self::assertIsInt(
                \file_put_contents(
                    $this->root . '/apps/providers.php',
                    '<?php ++$GLOBALS["parityUnexpectedDeclarationReads"]; throw new \\LogicException("source-only");',
                ),
            );
            $this->assertBindings(
                ArtifactPipelineTestSupport::runtimeContainerFromArtifacts($this->root),
                'root-web',
                20,
                'dual',
                'web',
            );
            self::assertSame(0, $GLOBALS['parityUnexpectedDeclarationReads']);
            self::assertSame($calls, ParityApplicationRootFixture::$calls);
            self::assertSame(0, ParityApplicationDualFixture::$registers);
        } finally {
            unset($GLOBALS['parityUnexpectedDeclarationReads']);
        }
    }

    public function testConsoleApplicationCommandDefinitionsAndOriginsMatchSourceAndCompiledComposition(): void
    {
        $this->declare(
            [ParityApplicationRootFixture::class],
            [],
            [ParityApplicationCommandProviderFixture::class],
        );

        $source = $this->boot(AppTarget::Console);
        $ops = $source->get(KernelOpsInterface::class);
        $compile = $ops->compileConfig(new KernelOpsRequest('console'));

        self::assertSame('success', $compile->outcome(), (string) $compile->reason());

        $input = new ArtifactRuntimeInputResolver()->resolve(
            new BootstrapInput($this->root, AppTarget::Console),
        );
        $compiled = new ArtifactRuntimeBooter()->boot($input);

        $expectedOrigin = [
            'kind' => 'application',
            'moduleId' => null,
            'providerClass' => ParityApplicationCommandProviderFixture::class,
            'enabledTargets' => ['console'],
        ];

        foreach ([$source, $compiled] as $container) {
            $availability = $container->get(CommandAvailabilityContextInterface::class);

            self::assertInstanceOf(ConsoleCommandAvailabilityContext::class, $availability);
            self::assertSame(
                $availability,
                $container->get(ConsoleCommandAvailabilityContext::class),
            );
            self::assertSame(['console', 'web'], $availability->projectTargets());
            self::assertSame(
                $expectedOrigin,
                $availability->originForService(ParityApplicationCommandFixture::class),
            );

            $command = $container->get(ParityApplicationCommandFixture::class);

            self::assertInstanceOf(ParityApplicationCommandFixture::class, $command);
            self::assertSame('console', $command->value);
            self::assertSame(ParityApplicationCommandFixture::NAME, $command->name());

            $tags = \array_values(
                \array_filter(
                    $container->get(TagRegistry::class)->all(ReservedTags::CLI_COMMAND),
                    static fn ($tag): bool => $tag->id() === ParityApplicationCommandFixture::class,
                ),
            );

            self::assertCount(1, $tags);
            self::assertSame(0, $tags[0]->priority());
            self::assertEquals(
                ParityApplicationCommandProviderFixture::commandMeta(),
                $tags[0]->meta(),
            );
        }

        self::assertSame(
            $source->get(ConfigRepositoryInterface::class)->all(),
            $compiled->get(ConfigRepositoryInterface::class)->all(),
        );
        self::assertSame(
            $source->get(ModulePlan::class)->toArray(),
            $compiled->get(ModulePlan::class)->toArray(),
        );

        $web = $this->boot(AppTarget::Web);

        self::assertInstanceOf(Container::class, $web);
        self::assertNotContains(ParityApplicationCommandFixture::class, $web->serviceIds());
        self::assertSame([], $web->get(TagRegistry::class)->all(ReservedTags::CLI_COMMAND));
        self::assertFalse($web->has(CommandAvailabilityContextInterface::class));
    }

    public function testProtectedBindingIdsAndImplementationClassesAreRejectedBeforeMerging(): void
    {
        $this->declare([ParityApplicationOperationFixture::class], []);
        foreach (
            [
                ...RuntimeContainerSeedIds::all(),
                BootstrapConfig::class,
                EnvRepositoryInterface::class,
                ...self::hostIdentities(),
            ] as $id
        ) {
            foreach (
                [
                    static fn (ContainerDefinitionBuilder $d) => $d->classService(
                        $id,
                        ParityApplicationValueFixture::class,
                        ['invalid'],
                    ),
                    static fn (ContainerDefinitionBuilder $d) => $d->alias($id, 'fixture.parity.safe'),
                    static fn (ContainerDefinitionBuilder $d) => $d->classMethodFactory(
                        $id,
                        ParityApplicationFactoryFixture::class,
                        'create',
                        ['invalid'],
                    ),
                    static fn (ContainerDefinitionBuilder $d) => $d->serviceMethodFactory(
                        $id,
                        'fixture.parity.factory',
                        'make',
                        ['invalid'],
                    ),
                ] as $operation
            ) {
                $this->assertContributionRejected($operation, 'definition-invalid');
            }
            $this->assertContributionRejected(
                static fn (ContainerDefinitionBuilder $d) => $d->tag('fixture.parity.tag', $id),
                'reference-invalid',
            );
            $this->assertContributionRejected(
                static fn (ContainerDefinitionBuilder $d) => $d->alias(
                    'fixture.parity.alias-target',
                    $id,
                ),
                'reference-invalid',
            );

            $this->assertContributionRejected(
                static fn (ContainerDefinitionBuilder $d) => $d->serviceMethodFactory(
                    'fixture.parity.factory-target',
                    $id,
                    'make',
                ),
                'reference-invalid',
            );
        }
        foreach (
            [
                ...self::hostIdentities(),
                BootstrapConfig::class,
                EnvRepositoryInterface::class,
            ] as $id
        ) {
            $this->assertContributionRejected(
                static fn (ContainerDefinitionBuilder $d) => $d->classService(
                    'fixture.parity.argument-reference',
                    ParityApplicationSeedFixture::class,
                    [
                        ContainerValueReference::service($id),
                    ],
                ),
                'reference-invalid',
            );

            $this->assertContributionRejected(
                static fn (ContainerDefinitionBuilder $d) => $d->requireService($id),
                'required-service-invalid',
            );
        }
        foreach (self::hostIdentities() as $class) {
            foreach ([$class, \strtolower($class)] as $identity) {
                $this->assertContributionRejected(
                    static fn (ContainerDefinitionBuilder $d) => $d->classService(
                        'fixture.parity.alternative',
                        $identity,
                    ),
                    'definition-invalid',
                );
            }
        }
        foreach (
            [
                BootstrapOverridesLoader::class => ['normalizePartialOverrides', [[]]],
                DotenvLoader::class => ['flattenLayers', [[]]],
                EnvRepositoryBuilder::class => ['snapshotSystemEnv', []],
                EnvironmentOverlayLoader::class => ['envNameForConfigPath', ['fixture.value']],
                PayloadNormalizer::class => ['normalizePayload', [[]]],
                StablePhpArrayDumper::class => ['dumpStable', [[]]],
            ] as $class => [$method, $arguments]
        ) {
            foreach ([$class, \strtolower($class)] as $identity) {
                $operation = static fn (ContainerDefinitionBuilder $d) => $d->classMethodFactory(
                    'fixture.parity.alternative',
                    $identity,
                    $method,
                    $arguments,
                );

                // The descriptor must pass Foundation admission before Kernel rejects its ownership.
                $definitions = new ContainerDefinitionBuilder();
                $operation($definitions);
                self::assertSame($identity, $definitions->build()->toDescriptorStream()[0]['factoryClass']);

                $this->assertContributionRejected($operation, 'definition-invalid');
            }
        }
        // These classes expose instance entrypoints, not a public static factory SPI.
        foreach (
            [
                ArtifactRuntimeInputResolver::class => 'resolve',
                KernelOpsHostBooter::class => 'boot',
            ] as $class => $method
        ) {
            $this->assertContributionRejected(
                static fn (ContainerDefinitionBuilder $d) => $d->classMethodFactory(
                    'fixture.parity.alternative',
                    $class,
                    $method,
                ),
                'definition-invalid',
            );
        }
    }

    public function testForbiddenOperationsCannotBeHiddenAndSourceBatchRemainsUnapplied(): void
    {
        $this->declare([ParityApplicationOperationFixture::class, ParityApplicationLaterFixture::class], []);
        $this->assertContributionRejected(static function (ContainerDefinitionBuilder $d): void {
            $d->classService('fixture.parity.alternative', ArtifactRuntimeInputResolver::class);
        }, 'definition-invalid');
        self::assertSame(0, ParityApplicationLaterFixture::$calls);
        $this->declare([ParityApplicationOperationFixture::class], []);
        $this->assertContributionRejected(static function (ContainerDefinitionBuilder $d): void {
            $d->classService('fixture.parity.alternative', ArtifactRuntimeInputResolver::class);
            $d->classService('fixture.parity.alternative', ParityApplicationValueFixture::class, ['allowed']);
        }, 'definition-invalid');
        $this->assertContributionRejected(static function (ContainerDefinitionBuilder $d): void {
            $d->classService(BootstrapConfig::class, ParityApplicationValueFixture::class, ['invalid']);
        }, 'definition-invalid');
    }

    public function testAdmissionDoesNotRewriteCaseSensitiveServiceIdsOrPrecedingModuleOperations(): void
    {
        $this->declare([ParityApplicationOperationFixture::class], []);
        $id = \strtolower(ArtifactRuntimeInputResolver::class);
        $class = \strtolower(ParityApplicationValueFixture::class);
        ParityApplicationOperationFixture::$operation = static function (ContainerDefinitionBuilder $d) use (
            $id,
            $class,
        ): void {
            $d->classService($id, $class, ['allowed'])
                ->alias('fixture.parity.MixedCaseAlias', $id);
        };
        $resolution = ArtifactPipelineTestSupport::moduleResolution([]);
        $graph = ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this)->compile(
            $resolution,
            [],
            $this->root,
        )->toArray();
        self::assertSame($class, $graph['services'][$id]['construction']['class']);
        self::assertSame($id, $graph['aliases']['fixture.parity.MixedCaseAlias']);
        self::assertSame(['allowed'], $graph['services'][$id]['arguments']);
        $builder = new ContainerBuilder();
        $builder->registerProviders($this->sourceProviders($resolution));
        $container = $builder->build();
        self::assertSame('allowed', $container->get($id)->value);
        self::assertSame($container->get($id), $container->get('fixture.parity.MixedCaseAlias'));
        $resolution = ArtifactPipelineTestSupport::moduleResolution([ParityApplicationModuleFixture::class]);
        ParityApplicationOperationFixture::$operation = static function (ContainerDefinitionBuilder $d): void {
            self::assertSame(ParityApplicationModuleFixture::$builderId, \spl_object_id($d));
            $d->classService('fixture.parity.safe', ParityApplicationValueFixture::class, ['application']);
        };
        $builder = new ContainerBuilder();
        $builder->registerProviders($this->sourceProviders($resolution));
        $container = $builder->build();
        self::assertInstanceOf(
            ArtifactRuntimeInputResolver::class,
            $container->get(ArtifactRuntimeInputResolver::class),
        );
        self::assertSame('application', $container->get('fixture.parity.safe')->value);
        self::assertSame(1, ParityApplicationModuleFixture::$calls);
        // Compile-host bindings are allowed in module-owned source registration only.
        $web = $this->bootWithOrdinaryApplication();
        self::assertInstanceOf(BootstrapOverridesLoader::class, $web->get(BootstrapOverridesLoader::class));
    }

    public function testProviderFailuresRetainCanonicalReasonsInPublicHostAndCompiler(): void
    {
        foreach ([false, true] as $classified) {
            ParityApplicationConstructorFixture::$classified = $classified;
            $this->declare([ParityApplicationConstructorFixture::class], []);
            $this->assertPublicAndCompiledFailure('provider-invalid');
        }
        $this->declare([ParityApplicationOperationFixture::class], []);
        ParityApplicationOperationFixture::$operation = static function (): never {
            throw new \RuntimeException('private-definition-failure');
        };
        $this->assertPublicAndCompiledFailure('provider-invalid');
        foreach (
            [
                'definition-invalid',
                'reference-invalid',
                'required-service-invalid',
                'provider-invalid',
            ] as $reason
        ) {
            ParityApplicationOperationFixture::$operation = static function () use ($reason): never {
                throw ContainerDefinitionInvalidException::withReason($reason);
            };
            $this->assertPublicAndCompiledFailure($reason);
        }
        ParityApplicationOperationFixture::$operation = static fn (ContainerDefinitionBuilder $d) => $d->classService(
            ArtifactRuntimeInputResolver::class,
            ParityApplicationValueFixture::class,
            ['invalid'],
        );
        $this->assertPublicAndCompiledFailure('definition-invalid');
        ParityApplicationOperationFixture::$operation = static fn (ContainerDefinitionBuilder $d) => $d->tag(
            'fixture.parity.tag',
            ArtifactRuntimeInputResolver::class,
        );
        $this->assertPublicAndCompiledFailure('reference-invalid');
        $this->declare(['Fixture\\Unavailable\\Provider'], []);
        $this->assertPublicAndCompiledFailure('provider-invalid');
        ArtifactPipelineTestSupport::writePhpReturn($this->root . '/config/app.php', ['debug' => 'private-invalid']);
        $this->assertHostFailure('host-boot-failed');
    }

    public function testRejectedApplicationContributionPreventsLaterProviderExecution(): void
    {
        $cases = [
            [
                'provider-invalid',
                static function (): void {
                    throw new \RuntimeException('private-definition-failure');
                },
            ],
            [
                'definition-invalid',
                static fn (ContainerDefinitionBuilder $d) => $d->classService(
                    ArtifactRuntimeInputResolver::class,
                    ParityApplicationValueFixture::class,
                    ['invalid'],
                ),
            ],
            [
                'reference-invalid',
                static fn (ContainerDefinitionBuilder $d) => $d->tag(
                    'fixture.parity.tag',
                    ArtifactRuntimeInputResolver::class,
                ),
            ],
            [
                'required-service-invalid',
                static fn (ContainerDefinitionBuilder $d) => $d->requireService(
                    ArtifactRuntimeInputResolver::class,
                ),
            ],
        ];

        foreach ([AppTarget::Web, AppTarget::Console] as $target) {
            $providers = [
                ParityApplicationOperationFixture::class,
                ParityApplicationFailingLaterFixture::class,
            ];

            $this->declare(
                $target === AppTarget::Web ? $providers : [],
                [],
                $target === AppTarget::Console ? $providers : [],
            );

            foreach ($cases as [$reason, $operation]) {
                ParityApplicationOperationFixture::$operation = $operation;
                $calls = ParityApplicationOperationFixture::$calls;

                $this->assertPublicAndCompiledFailure($reason, $target);

                self::assertSame($calls + 2, ParityApplicationOperationFixture::$calls);
                self::assertSame(0, ParityApplicationFailingLaterFixture::$calls);
            }

            // The later provider must independently produce a different failure.
            $this->declare(
                $target === AppTarget::Web ? [ParityApplicationFailingLaterFixture::class] : [],
                [],
                $target === AppTarget::Console ? [ParityApplicationFailingLaterFixture::class] : [],
            );

            $this->assertPublicAndCompiledFailure('provider-invalid', $target);
            self::assertSame(2, ParityApplicationFailingLaterFixture::$calls);

            ParityApplicationFailingLaterFixture::$calls = 0;
        }
    }

    public function testProtectedAvailabilityInputsCannotBeOverwrittenByApplicationProviders(): void
    {
        $this->declare(
            [],
            [],
            [
                ParityApplicationOperationFixture::class,
                ParityApplicationFailingLaterFixture::class,
            ],
        );

        foreach (
            [
                CommandAvailabilityContextInterface::class,
                ConsoleCommandAvailabilityContext::class,
            ] as $id
        ) {
            foreach (
                [
                    [
                        'definition-invalid',
                        static fn (ContainerDefinitionBuilder $d) => $d->classService(
                            $id,
                            ParityApplicationValueFixture::class,
                            ['invalid'],
                        ),
                    ],
                    [
                        'definition-invalid',
                        static fn (ContainerDefinitionBuilder $d) => $d->alias(
                            $id,
                            'fixture.parity.safe',
                        ),
                    ],
                    [
                        'reference-invalid',
                        static fn (ContainerDefinitionBuilder $d) => $d->alias(
                            'fixture.parity.availability',
                            $id,
                        ),
                    ],
                    [
                        'reference-invalid',
                        static fn (ContainerDefinitionBuilder $d) => $d->tag(
                            'fixture.parity.tag',
                            $id,
                        ),
                    ],
                ] as [$reason, $operation]
            ) {
                ParityApplicationOperationFixture::$operation = $operation;

                $this->assertPublicAndCompiledFailure($reason, AppTarget::Console);
                self::assertSame(0, ParityApplicationFailingLaterFixture::$calls);
            }
        }

        foreach (
            [
                ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROJECT_TARGETS,
                ContainerGraphCompletenessValidator::PARAM_CONSOLE_SERVICE_ORIGINS,
                ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROVIDER_PLAN,
            ] as $parameter
        ) {
            ParityApplicationOperationFixture::$operation = static fn (ContainerDefinitionBuilder $d) => $d->parameter(
                $parameter,
                [],
            );

            $this->assertPublicAndCompiledFailure('definition-invalid', AppTarget::Console);
            self::assertSame(0, ParityApplicationFailingLaterFixture::$calls);
        }
    }

    public function testCapturedApplicationAdmissionUsesOnlyProviderLocalRequiredServices(): void
    {
        foreach ([AppTarget::Web, AppTarget::Console] as $target) {
            $resolution = self::fixtureResolution(
                $target,
                [ParityApplicationRequiredServiceModuleFixture::class],
            );

            $providers = [
                ParityApplicationOperationFixture::class,
                ParityApplicationLaterFixture::class,
            ];
            $this->declare(
                $target === AppTarget::Web ? $providers : [],
                [],
                $target === AppTarget::Console ? $providers : [],
            );

            ParityApplicationOperationFixture::$operation = static fn (
                ContainerDefinitionBuilder $d,
            ) => $d->requireService(
                'fixture.parity.alternative',
            );

            $builder = new ContainerBuilder();
            $nativeService = new ArtifactRuntimeInputResolver();
            $builder->instance(ArtifactRuntimeInputResolver::class, $nativeService);

            $calls = ParityApplicationLaterFixture::$calls;

            self::assertSame(
                [
                    [ArtifactRuntimeInputResolver::class],
                    ['fixture.parity.alternative'],
                    [],
                ],
                $this->registerCapturedProviders($builder, $resolution),
            );

            self::assertSame($calls + 1, ParityApplicationLaterFixture::$calls);

            $container = $builder->build();

            self::assertSame($nativeService, $container->get(ArtifactRuntimeInputResolver::class));
            self::assertSame('replacement', $container->get('fixture.parity.safe')->value);
            self::assertSame('allowed', $container->get('fixture.parity.alternative')->value);

            // The preceding native requirement is source-only. Application
            // admission must succeed before final compiled graph validation.
            self::assertRejected(
                fn () => ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this)->compile(
                    $resolution,
                    [],
                    $this->root,
                ),
                'required-service-invalid',
            );
            self::assertSame($calls + 2, ParityApplicationLaterFixture::$calls);

            $providers = [
                ParityApplicationOperationFixture::class,
                ParityApplicationFailingLaterFixture::class,
            ];
            $this->declare(
                $target === AppTarget::Web ? $providers : [],
                [],
                $target === AppTarget::Console ? $providers : [],
            );

            // Repeating an existing native required-service identity must
            // remain visible in the current application's local evidence.
            ParityApplicationOperationFixture::$operation = static fn (
                ContainerDefinitionBuilder $d,
            ) => $d->requireService(
                ArtifactRuntimeInputResolver::class,
            );

            $builder = new ContainerBuilder();
            $original = new ParityApplicationValueFixture('original');
            $builder->instance('fixture.parity.safe', $original);
            $builder->instance(ArtifactRuntimeInputResolver::class, $nativeService);

            $before = $builder->serviceIds();
            $tags = $builder->tagRegistry()->tagNames();
            $calls = ParityApplicationOperationFixture::$calls;

            self::assertRejected(
                fn () => $this->registerCapturedProviders($builder, $resolution),
                'required-service-invalid',
            );

            self::assertSame($before, $builder->serviceIds());
            self::assertSame($tags, $builder->tagRegistry()->tagNames());
            self::assertSame($original, $builder->build()->get('fixture.parity.safe'));
            self::assertSame($calls + 1, ParityApplicationOperationFixture::$calls);
            self::assertSame(0, ParityApplicationFailingLaterFixture::$calls);

            self::assertRejected(
                fn () => ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this)->compile(
                    $resolution,
                    [],
                    $this->root,
                ),
                'required-service-invalid',
            );

            self::assertSame($calls + 2, ParityApplicationOperationFixture::$calls);
            self::assertSame(0, ParityApplicationFailingLaterFixture::$calls);
        }
    }

    public function testFinalCommandOwnershipAdmissionRemainsIndependentOfImmediateAdmission(): void
    {
        $this->declare(
            [],
            [],
            [
                ParityApplicationCommandProviderFixture::class,
                ParityApplicationOperationFixture::class,
            ],
        );

        ParityApplicationOperationFixture::$operation = static fn (ContainerDefinitionBuilder $d) => $d->classService(
            ParityApplicationCommandFixture::class,
            ParityApplicationCommandFixture::class,
            ['replacement'],
        );

        $calls = ParityApplicationOperationFixture::$calls;

        $this->assertHostFailure('definition-invalid', AppTarget::Console);

        self::assertSame($calls + 1, ParityApplicationOperationFixture::$calls);

        self::assertRejected(
            fn () => ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this)->compile(
                self::fixtureResolution(AppTarget::Console),
                ['fixture' => ['value' => 'console']],
                $this->root,
            ),
            'definition-invalid',
        );

        self::assertSame($calls + 2, ParityApplicationOperationFixture::$calls);
    }

    public function testGraphCompletenessRemainsIndependentOfContributionAdmission(): void
    {
        $this->declare([ParityApplicationOperationFixture::class], []);
        foreach (
            [
                'reference-invalid' => static fn (ContainerDefinitionBuilder $d) => $d->tag(
                    'fixture.parity.tag',
                    'fixture.missing.service',
                ),
                'required-service-invalid' => static fn (ContainerDefinitionBuilder $d) => $d->requireService(
                    'fixture.missing.service',
                ),
            ] as $reason => $operation
        ) {
            ParityApplicationOperationFixture::$operation = $operation;
            $resolution = ArtifactPipelineTestSupport::moduleResolution([]);
            $definitions = new ContainerDefinitionBuilder();
            $adapter = $this->sourceProviders($resolution)[0];
            $adapter->define($definitions, new ContainerDefinitionContext([]));
            self::assertSame(
                $reason === 'required-service-invalid' ? ['fixture.missing.service'] : [],
                $definitions->build()->requiredServiceIds(),
            );
            self::assertRejected(
                fn () => ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this)->compile(
                    $resolution,
                    [],
                    $this->root,
                ),
                $reason,
            );
        }

        ParityApplicationOperationFixture::$operation = static fn (ContainerDefinitionBuilder $d) => $d->classService(
            'fixture.parity.missing',
            ParityApplicationSeedFixture::class,
            [ContainerValueReference::service('fixture.missing.service')],
        );
        $definitions = new ContainerDefinitionBuilder();
        $this->sourceProviders($resolution)[0]->define($definitions, new ContainerDefinitionContext([]));
        try {
            ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this)->compile($resolution, [], $this->root);
            self::fail('Expected missing argument service rejection from the canonical compiler.');
        } catch (ContainerCompileFailedException $exception) {
            self::assertSame(ContainerCompileFailedException::REASON_GRAPH_INVALID, $exception->reason());
            self::assertSame('CORETSIA_CONTAINER_COMPILE_FAILED: container-compile-failed', $exception->getMessage());
        }

        // Completeness is checked on the final graph, not per-provider.
        $this->declare([ParityApplicationOperationFixture::class, ParityApplicationLaterFixture::class], []);
        ParityApplicationOperationFixture::$operation = static fn (ContainerDefinitionBuilder $d) => $d->requireService(
            'fixture.parity.alternative',
        );
        $graph = ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this)->compile(
            $resolution,
            [],
            $this->root,
        )->toArray();
        self::assertArrayHasKey('fixture.parity.alternative', $graph['services']);
        $builder = new ContainerBuilder();
        $builder->registerProviders($this->sourceProviders($resolution));
        self::assertSame('allowed', $builder->build()->get('fixture.parity.alternative')->value);
    }

    private function bootWithOrdinaryApplication(): ContainerInterface
    {
        $this->declare([ParityApplicationRootFixture::class], []);
        return $this->boot(AppTarget::Web);
    }

    private function boot(AppTarget $target): ContainerInterface
    {
        return new KernelOpsHostBooter()->bootForTarget(new KernelOpsHostInput($this->root), $target);
    }

    private static function resolution(ContainerInterface $host): ModuleResolution
    {
        $execution = $host->get(KernelOpsExecutionServices::class);
        $resolution = $execution->moduleResolutionOrchestrator()->resolve($host->get(BootstrapConfig::class));
        self::assertSame($host->get(ModulePlan::class)->toArray(), $resolution->plan()->toArray());
        return $resolution;
    }

    private function graph(ContainerInterface $host, ModuleResolution $resolution): DefinitionGraph
    {
        $before = \count(ParityApplicationRootFixture::$calls);
        $graph = ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this)->compile(
            moduleResolution: $resolution,
            compiledConfig: $host->get(ConfigRepositoryInterface::class)->all(),
            applicationRoot: $this->root,
        );
        self::assertSame(2, \count(ParityApplicationRootFixture::$calls) - $before);
        return $graph;
    }

    private function assertBindings(
        ContainerInterface $container,
        string $value,
        int $priority,
        string $owner,
        string $target,
    ): void {
        self::assertSame($value, $container->get('fixture.parity.value')->value);
        self::assertSame($container->get('fixture.parity.value'), $container->get('fixture.parity.alias'));
        self::assertSame('static-' . $target, $container->get('fixture.parity.static')->value);
        self::assertSame('method-' . $target, $container->get('fixture.parity.method')->value);
        self::assertSame(
            $container->get(ConfigRepositoryInterface::class),
            $container->get('fixture.parity.seed')->config,
        );
        self::assertInstanceOf(RouteProviderInterface::class, $container->get('fixture.parity.routes'));
        $tags = $container->get(TagRegistry::class)->all(ReservedTags::ROUTING_ROUTE_PROVIDER);
        self::assertCount(1, $tags);
        self::assertSame('fixture.parity.routes', $tags[0]->id());
        self::assertSame($priority, $tags[0]->priority());
        self::assertSame(['owner' => $owner], $tags[0]->meta());
        self::assertSame($target, $container->get(ModulePlan::class)->app());
    }

    /**
     * @param list<string> $web
     * @param list<string> $api
     * @param list<string> $console
     */
    private function declare(array $web, array $api, array $console = []): void
    {
        ArtifactPipelineTestSupport::writePhpReturn(
            $this->root . '/apps/providers.php',
            ['web' => $web, 'api' => $api, 'console' => $console],
        );
    }

    /** @return list<ServiceProviderInterface> */
    private function sourceProviders(
        ModuleResolution $resolution,
        ?ContainerProviderPlan $plan = null,
    ): array {
        $plan ??= new ContainerProviderPlanResolver()->resolve($resolution, $this->root);
        $providers = new \ReflectionMethod(KernelOpsHostBooter::class, 'sourceProviders')->invoke(
            null,
            $plan,
            new ContainerGraphCompletenessValidator(),
        );
        foreach ($providers as $provider) {
            self::assertInstanceOf(KernelOpsSourceDefinitionProviderAdapter::class, $provider);
        }
        return $providers;
    }

    /**
     * @param list<string> $nativeProviders
     */
    private static function fixtureResolution(
        AppTarget $target,
        array $nativeProviders = [],
    ): ModuleResolution {
        $resolution = ArtifactPipelineTestSupport::moduleResolution($nativeProviders);

        if ($target === AppTarget::Web) {
            return $resolution;
        }

        $localPlan = $resolution->plan();
        $consolePlan = new ModulePlan(
            app: AppTarget::Console->value,
            enabled: $localPlan->enabled(),
            excluded: $localPlan->excluded(),
            topologicalOrder: $localPlan->topologicalOrder(),
            modules: \array_values($localPlan->modules()),
        );

        return new ModuleResolution(
            manifest: $resolution->manifest(),
            plan: $consolePlan,
            projectTargets: ['console'],
            projectModulePlans: ['console' => $consolePlan],
        );
    }

    /**
     * @return list<list<string>>
     */
    private function registerCapturedProviders(
        ContainerBuilder $builder,
        ModuleResolution $resolution,
    ): array {
        $plan = new ContainerProviderPlanResolver()->resolve($resolution, $this->root);
        $validator = new ContainerGraphCompletenessValidator();
        $requiredServiceIds = [];

        $builder->registerProviders(
            providers: $this->sourceProviders($resolution, $plan),
            admitRegistrations: static function (array $registrations) use (
                $plan,
                $validator,
                $resolution,
                &$requiredServiceIds,
            ): void {
                $validator->validateProviderRegistrations(
                    providerPlan: $plan,
                    registrations: $registrations,
                    console: $resolution->plan()->app() === AppTarget::Console->value,
                );

                foreach ($registrations as $registration) {
                    $requiredServiceIds[] = $registration['definitions']->requiredServiceIds();
                }
            },
        );

        return $requiredServiceIds;
    }

    private function assertContributionRejected(\Closure $operation, string $reason): void
    {
        ParityApplicationOperationFixture::$operation = $operation;
        $resolution = ArtifactPipelineTestSupport::moduleResolution([]);
        $builder = new ContainerBuilder();
        $original = new ParityApplicationValueFixture('original');
        $builder->instance('fixture.parity.safe', $original);
        $bootstrap = ArtifactPipelineTestSupport::bootstrapConfig($this->root);
        $env = ArtifactPipelineTestSupport::envRepository();
        $builder->instance(BootstrapConfig::class, $bootstrap);
        $builder->instance(EnvRepositoryInterface::class, $env);
        $before = $builder->serviceIds();
        $tags = $builder->tagRegistry()->tagNames();
        $providers = $this->sourceProviders($resolution);
        $calls = ParityApplicationOperationFixture::$calls;
        self::assertRejected(static fn () => $builder->registerProviders($providers), $reason);
        self::assertSame($calls + 1, ParityApplicationOperationFixture::$calls);
        self::assertSame($before, $builder->serviceIds());
        self::assertSame($tags, $builder->tagRegistry()->tagNames());
        self::assertSame($original, $builder->build()->get('fixture.parity.safe'));
        self::assertSame($bootstrap, $builder->build()->get(BootstrapConfig::class));
        self::assertSame($env, $builder->build()->get(EnvRepositoryInterface::class));
        self::assertRejected(
            fn () => ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this)->compile(
                $resolution,
                [],
                $this->root,
            ),
            $reason,
        );
        self::assertSame($calls + 2, ParityApplicationOperationFixture::$calls);
    }

    private function assertPublicAndCompiledFailure(
        string $reason,
        AppTarget $target = AppTarget::Web,
    ): void {
        $this->assertHostFailure($reason, $target);
        self::assertRejected(
            fn () => ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this)->compile(
                self::fixtureResolution($target),
                [],
                $this->root,
            ),
            $reason,
        );
    }

    private function assertHostFailure(
        string $reason,
        AppTarget $target = AppTarget::Web,
    ): void {
        try {
            $this->boot($target);
            self::fail('Expected classified source-host rejection.');
        } catch (KernelOpsFailedException $exception) {
            self::assertSame($reason, $exception->reason());
            self::assertSame('CORETSIA_KERNEL_OPS_FAILED: ' . $reason, $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
    }

    private static function assertRejected(callable $operation, string $reason): void
    {
        try {
            $operation();
            self::fail('Expected classified definition rejection.');
        } catch (ContainerDefinitionInvalidException $exception) {
            self::assertSame($reason, $exception->reason());
            self::assertSame(
                'CORETSIA_CONTAINER_DEFINITION_INVALID: container-definition-invalid',
                $exception->getMessage(),
            );
        }
    }

    /** @return list<class-string> */
    private static function hostIdentities(): array
    {
        return [
            ArtifactRuntimeInputResolver::class,
            BootstrapOverridesLoader::class,
            BootstrapConfigResolver::class,
            BootstrapSourceResolver::class,
            DotenvLoader::class,
            EnvRepositoryBuilder::class,
            ModePresetSchemaValidator::class,
            ModuleIdSetNormalizer::class,
            PresetNamespaceResolver::class,
            ModuleSelectionFactory::class,
            ModuleResolutionOrchestrator::class,
            TopologicalSorter::class,
            ComposerManifestReader::class,
            ManifestReaderInterface::class,
            ModePresetLoaderFactory::class,
            ModuleGraphResolver::class,
            ModulePlanResolver::class,
            ContainerProviderPlanResolver::class,
            ConfigNamespaceGuard::class,
            DirectiveProcessor::class,
            ConfigMerger::class,
            ConfigRulesLoader::class,
            ConfigValidator::class,
            ConfigExplainer::class,
            PackageDefaultsConfigLoader::class,
            ApplicationConfigLoader::class,
            EnvironmentOverlayLoader::class,
            ConfigKernel::class,
            ComposerPackageInstallPathResolver::class,
            ConfigSourceLocationBuilder::class,
            PayloadNormalizer::class,
            StablePhpArrayDumper::class,
            ArtifactEnvelopeFactory::class,
            ArtifactGenerationPathResolver::class,
            ArtifactGenerationManifestBuilder::class,
            ArtifactGenerationManifestValidator::class,
            ArtifactGenerationLock::class,
            ArtifactGenerationValidator::class,
            ArtifactGenerationPublisher::class,
            ArtifactGenerationLocator::class,
            ArtifactPathResolver::class,
            DeterministicFileLister::class,
            ContainerGraphFingerprintBucketBuilder::class,
            ConfigFingerprintInputBuilder::class,
            FingerprintExplainer::class,
            FingerprintCalculator::class,
            ArtifactWriter::class,
            ModuleManifestBuilder::class,
            CompiledConfigBuilder::class,
            CompiledContainerBuilder::class,
            PhpArtifactReader::class,
            ArtifactSchemaValidator::class,
            CompiledContainerFactory::class,
            ContainerCompiler::class,
            ContainerGraphCompletenessValidator::class,
            RuntimeContainerGraphCompiler::class,
            ArtifactCompiler::class,
            CacheVerifier::class,
            KernelArtifactOperation::class,
            KernelOpsHostBooter::class,
            KernelOpsHostInput::class,
            KernelOpsHostSeedConfigLoader::class,
            KernelOpsExecutionServices::class,
            KernelOpsSourceDefinitionProviderAdapter::class,
            KernelOpsFacade::class,
            KernelOpsInterface::class,
        ];
    }
}

final class ParityApplicationRootFixture implements ContainerDefinitionProviderInterface
{
    /** @var list<string> */
    public static array $calls = [];

    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $value = $context->configRoot('fixture')['value'];
        self::$calls[] = 'root:' . $value;
        $definitions
            ->classService('fixture.parity.value', ParityApplicationValueFixture::class, ['root-' . $value])
            ->alias('fixture.parity.alias', 'fixture.parity.value')
            ->classService('fixture.parity.routes', ParityApplicationRouteFixture::class)
            ->tag(ReservedTags::ROUTING_ROUTE_PROVIDER, 'fixture.parity.routes', 10, ['owner' => 'root'])
            ->classService(
                'fixture.parity.seed',
                ParityApplicationSeedFixture::class,
                [ContainerValueReference::service(ConfigRepositoryInterface::class)],
            )
            ->requireService(ConfigRepositoryInterface::class);
        new ParityApplicationDelegateFixture()->contribute($definitions, $value);
    }
}

final class ParityApplicationDelegateFixture
{
    public function contribute(ContainerDefinitionBuilder $definitions, string $value): void
    {
        $definitions
            ->classService('fixture.parity.factory', ParityApplicationFactoryFixture::class)
            ->classMethodFactory(
                'fixture.parity.static',
                ParityApplicationFactoryFixture::class,
                'create',
                ['static-' . $value],
            )
            ->serviceMethodFactory('fixture.parity.method', 'fixture.parity.factory', 'make', ['method-' . $value]);
    }
}

class ParityApplicationDualFixture implements ContainerDefinitionProviderInterface, ServiceProviderInterface
{
    public static int $registers = 0;

    public function register(ContainerBuilder $builder): void
    {
        ++self::$registers;
        throw new \LogicException('application-register-must-not-run');
    }

    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $value = $context->configRoot('fixture')['value'];
        ParityApplicationRootFixture::$calls[] = 'dual:' . $value;
        $definitions
            ->classService('fixture.parity.value', ParityApplicationValueFixture::class, ['dual-' . $value])
            ->tag(ReservedTags::ROUTING_ROUTE_PROVIDER, 'fixture.parity.routes', 20, ['owner' => 'dual']);
    }
}

final class ParityApplicationEquivalentDualFixture extends ParityApplicationDualFixture
{
}

final class ParityApplicationOperationFixture implements ContainerDefinitionProviderInterface
{
    public static ?\Closure $operation = null;
    public static int $calls = 0;

    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        ++self::$calls;
        $definitions->classService('fixture.parity.safe', ParityApplicationValueFixture::class, ['replacement']);
        (self::$operation)($definitions);
    }
}

final class ParityApplicationLaterFixture implements ContainerDefinitionProviderInterface
{
    public static int $calls = 0;

    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        ++self::$calls;
        $definitions->classService('fixture.parity.alternative', ParityApplicationValueFixture::class, ['allowed']);
    }
}

final class ParityApplicationModuleFixture implements ContainerDefinitionProviderInterface
{
    public static int $calls = 0;
    public static ?int $builderId = null;

    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        ++self::$calls;
        self::$builderId = \spl_object_id($definitions);
        $definitions->classService(ArtifactRuntimeInputResolver::class, ArtifactRuntimeInputResolver::class);
    }
}

final class ParityApplicationFailingLaterFixture implements ContainerDefinitionProviderInterface
{
    public static int $calls = 0;

    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        ++self::$calls;

        throw new \RuntimeException('private-later-provider-failure');
    }
}

final class ParityApplicationRequiredServiceModuleFixture implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $definitions->requireService(ArtifactRuntimeInputResolver::class);
    }
}

final class ParityApplicationCommandProviderFixture implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $definitions
            ->classService(
                ParityApplicationCommandFixture::class,
                ParityApplicationCommandFixture::class,
                [$context->configRoot('fixture')['value']],
            )
            ->tag(
                ReservedTags::CLI_COMMAND,
                ParityApplicationCommandFixture::class,
                priority: 0,
                meta: self::commandMeta(),
            );
    }

    /**
     * @return array<string, mixed>
     */
    public static function commandMeta(): array
    {
        return [
            'name' => ParityApplicationCommandFixture::NAME,
            'summary' => ParityApplicationCommandFixture::SUMMARY,
            'group' => ParityApplicationCommandFixture::GROUP,
            'hidden' => ParityApplicationCommandFixture::HIDDEN,
            'arguments' => ParityApplicationCommandFixture::ARGUMENTS,
            'options' => ParityApplicationCommandFixture::OPTIONS,
            'scope' => ParityApplicationCommandFixture::SCOPE,
        ];
    }
}

final readonly class ParityApplicationCommandFixture implements CommandInterface
{
    public const string NAME = 'fixture:parity';
    public const string SUMMARY = 'Execute the application parity fixture command.';
    public const string GROUP = 'fixture';
    public const bool HIDDEN = false;
    public const array ARGUMENTS = [];
    public const array OPTIONS = [];
    public const array SCOPE = [
        'kind' => 'console',
        'targets' => [['app' => 'console']],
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

final class ParityApplicationConstructorFixture implements ContainerDefinitionProviderInterface
{
    public static bool $classified = false;

    public function __construct()
    {
        if (self::$classified) {
            throw ContainerDefinitionInvalidException::withReason('reference-invalid');
        }
        throw new \RuntimeException('private-constructor-failure');
    }

    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        throw new \LogicException('unreachable');
    }
}

final readonly class ParityApplicationValueFixture
{
    public function __construct(public string $value)
    {
    }
}

final readonly class ParityApplicationSeedFixture
{
    public function __construct(public ConfigRepositoryInterface $config)
    {
    }
}

final class ParityApplicationFactoryFixture
{
    public static function create(string $value): ParityApplicationValueFixture
    {
        return new ParityApplicationValueFixture($value);
    }

    public function make(string $value): ParityApplicationValueFixture
    {
        return self::create($value);
    }
}

final class ParityApplicationRouteFixture implements RouteProviderInterface
{
    public function id(): string
    {
        return 'fixture.parity.routes';
    }

    public function routes(): array
    {
        return [];
    }
}
