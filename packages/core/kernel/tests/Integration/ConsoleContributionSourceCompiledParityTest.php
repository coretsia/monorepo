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
use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Kernel\Ops\Exception\KernelOpsFailedException;
use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsRequest;
use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Artifacts\Builders\CompiledConfigBuilder;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGeneration;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationId;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationPathResolver;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\ArtifactRuntimeBooter;
use Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver;
use Coretsia\Kernel\Boot\BootstrapInput;
use Coretsia\Kernel\Container\ContainerGraphCompletenessValidator;
use Coretsia\Kernel\Container\Exception\ContainerCompileFailedException;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Command\CacheVerifyCommand;
use Coretsia\Platform\Cli\Command\ConfigCompileCommand;
use Coretsia\Platform\Cli\Command\ConfigDebugCommand;
use Coretsia\Platform\Cli\Command\ConfigHashCommand;
use Coretsia\Platform\Cli\Command\ConfigValidateCommand;
use Coretsia\Platform\Cli\Command\DebugModulesCommand;
use Coretsia\Platform\Http\Console\MaintenanceDisableCommand;
use Coretsia\Platform\Http\Console\MaintenanceEnableCommand;
use Coretsia\Platform\Http\Console\MaintenanceStatusCommand;
use Coretsia\Platform\Http\Provider\HttpConsoleServiceProvider;
use Coretsia\Platform\Routing\Console\RoutesCompileCommand;
use Coretsia\Platform\Routing\Console\RoutesValidateCommand;
use Coretsia\Platform\Routing\Provider\RoutingConsoleServiceProvider;
use Coretsia\Platform\Worker\Console\WorkerHealthCommand;
use Coretsia\Platform\Worker\Console\WorkerStartCommand;
use Coretsia\Platform\Worker\Console\WorkerStatusCommand;
use Coretsia\Platform\Worker\Console\WorkerStopCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConsoleContributionSourceCompiledParityTest extends TestCase
{
    private const array SOURCE_ONLY_COMMANDS = [
        CacheVerifyCommand::class,
        ConfigCompileCommand::class,
        ConfigDebugCommand::class,
        ConfigHashCommand::class,
        ConfigValidateCommand::class,
        DebugModulesCommand::class,
    ];

    private string $root;

    protected function setUp(): void
    {
        $this->root = ArtifactPipelineTestSupport::temporaryRoot('console-contribution-parity');
        ArtifactPipelineTestSupport::writePhpReturn($this->root . '/config/logging.php', ['driver' => 'null']);
    }

    protected function tearDown(): void
    {
        ArtifactPipelineTestSupport::removeTree($this->root);
    }

    #[DataProvider('projectTargetCombinations')]
    public function testActualConsoleCommandTagsAndAvailabilitySurviveArtifactBoot(array $activeTargets): void
    {
        $this->configure($activeTargets);
        $targets = \array_values(\array_unique([...$activeTargets, 'console']));
        \sort($targets, \SORT_STRING);
        $routingTargets = \array_values(\array_intersect(['api', 'web'], $targets));

        $source = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($this->root));
        self::assertInstanceOf(Container::class, $source);
        $ops = $source->get(KernelOpsInterface::class);
        $request = new KernelOpsRequest('console');
        $hash = $ops->hashConfig($request);
        self::assertSame('success', $hash->outcome(), (string) $hash->reason());
        $id = $hash->data()['generation_id'];
        self::assertDirectoryDoesNotExist($this->root . '/var/cache');

        $generation = $this->compile($ops, 'console', $id);
        $compiled = $this->bootArtifact(AppTarget::Console);
        $graph = ArtifactPipelineTestSupport::readArtifactEnvelope($generation->containerPath())['payload'];
        $sourceAvailability = $source->get(CommandAvailabilityContextInterface::class);
        $compiledAvailability = $compiled->get(CommandAvailabilityContextInterface::class);

        foreach ([$source, $compiled] as $container) {
            $context = $container->get(CommandAvailabilityContextInterface::class);
            self::assertInstanceOf(ConsoleCommandAvailabilityContext::class, $context);
            self::assertSame($context, $container->get(ConsoleCommandAvailabilityContext::class));
            self::assertSame($targets, $context->projectTargets());
            self::assertFalse($container->get(ModulePlan::class)->hasEnabledModule('platform.routing'));
            self::assertFalse($container->get(ModulePlan::class)->hasEnabledModule('platform.http'));
            self::assertFalse($container->get(ModulePlan::class)->hasEnabledModule('platform.worker'));

            $catalog = $container->get(CommandCatalog::class);
            self::assertInstanceOf(CommandCatalog::class, $catalog);

            foreach ([RoutesCompileCommand::class, RoutesValidateCommand::class] as $class) {
                if ($routingTargets === []) {
                    self::assertNull($catalog->find($class::NAME));
                    self::assertNotContains($class, $container->serviceIds());
                    self::assertNull($context->originForService($class));
                    continue;
                }

                $descriptor = $catalog->require($class::NAME);
                self::assertSame($class, $descriptor->serviceId());
                self::assertSame(['api', 'web'], $descriptor->scope()->targets());
                self::assertSame('app', $descriptor->scope()->selector());
                self::assertSame($routingTargets, $descriptor->effectiveTargets());
                self::assertSame('platform.routing', $descriptor->owner());
                self::assertSame([
                    'kind' => 'contribution',
                    'moduleId' => 'platform.routing',
                    'providerClass' => RoutingConsoleServiceProvider::class,
                    'enabledTargets' => $routingTargets,
                ], $context->originForService($class));
                self::assertInstanceOf($class, $container->get($class));
            }

            foreach (
                [
                    MaintenanceEnableCommand::class,
                    MaintenanceDisableCommand::class,
                    MaintenanceStatusCommand::class,
                ] as $class
            ) {
                $descriptor = $catalog->require($class::NAME);
                self::assertSame($class, $descriptor->serviceId());
                self::assertSame('project', $descriptor->scope()->kind());
                self::assertSame([], $descriptor->scope()->targets());
                self::assertNull($descriptor->scope()->selector());
                self::assertSame([], $descriptor->effectiveTargets());
                self::assertSame([
                    'kind' => 'project-contribution',
                    'moduleId' => 'platform.http',
                    'providerClass' => HttpConsoleServiceProvider::class,
                    'enabledTargets' => $routingTargets,
                ], $context->originForService($class));
                self::assertInstanceOf($class, $container->get($class));
            }

            if (\in_array('worker', $targets, true)) {
                self::assertSame(['worker'], $catalog->require(WorkerStartCommand::NAME)->effectiveTargets());
            } else {
                self::assertNull($catalog->find(WorkerStartCommand::NAME));
            }
            foreach ([WorkerStopCommand::class, WorkerStatusCommand::class, WorkerHealthCommand::class] as $class) {
                self::assertSame([], $catalog->require($class::NAME)->effectiveTargets());
            }
        }

        $sourceTags = self::tags($source);
        $compiledTags = self::tags($compiled);
        $sourceDescriptors = self::descriptors($source);

        foreach (self::SOURCE_ONLY_COMMANDS as $class) {
            self::assertArrayHasKey($class, $sourceTags);
            self::assertArrayNotHasKey($class, $compiledTags);
            self::assertArrayNotHasKey($class, $graph['services']);
            self::assertNotContains($class, $compiled->serviceIds());
            self::assertSame('native', $sourceAvailability->originForService($class)['kind']);
            self::assertNull($compiledAvailability->originForService($class));
            unset($sourceTags[$class], $sourceDescriptors[$class::NAME]);
        }

        self::assertSame(\array_keys($sourceTags), \array_keys($compiledTags));
        self::assertEquals($sourceTags, $compiledTags);
        self::assertEquals($sourceDescriptors, self::descriptors($compiled));
        foreach (\array_keys($compiledTags) as $class) {
            self::assertArrayHasKey($class, $graph['services']);
            self::assertNotNull($compiledAvailability->originForService($class));
            self::assertSame(
                $sourceAvailability->originForService($class),
                $compiledAvailability->originForService($class),
            );
        }

        $parameters = $graph['parameters'];
        self::assertSame(
            \array_map(static fn (string $target): array => ['app' => $target], $targets),
            $parameters[ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROJECT_TARGETS],
        );
        $encodedOrigins = \array_column(
            $parameters[ContainerGraphCompletenessValidator::PARAM_CONSOLE_SERVICE_ORIGINS],
            null,
            'serviceId',
        );
        foreach (\array_keys($compiledTags) as $serviceId) {
            $origin = $compiledAvailability->originForService($serviceId);
            self::assertNotNull($origin);
            self::assertSame(
                \array_map(static fn (string $target): array => ['app' => $target], $origin['enabledTargets']),
                $encodedOrigins[$serviceId]['enabledTargets'],
            );
        }
        $artifactTags = \array_column($graph['tags'][ReservedTags::CLI_COMMAND], null, 'id');
        self::assertSame(\array_keys($compiledTags), \array_keys($artifactTags));
        foreach ($compiledTags as $serviceId => [$priority, $metadata]) {
            self::assertSame($priority, $artifactTags[$serviceId]['priority']);
            self::assertEquals($metadata, $artifactTags[$serviceId]['meta']);
        }

        $manifest = ArtifactPipelineTestSupport::readArtifactEnvelope($generation->moduleManifestPath());
        $config = ArtifactPipelineTestSupport::readArtifactEnvelope($generation->configPath());
        self::assertEquals($source->get(ModulePlan::class)->toArray(), $manifest['payload']);
        self::assertSame($source->get(ModulePlan::class)->toArray(), $compiled->get(ModulePlan::class)->toArray());
        self::assertEquals($source->get(ConfigRepositoryInterface::class)->all(), $config['payload']['config']);
        self::assertEquals($config['payload']['config'], $compiled->get(ConfigRepositoryInterface::class)->all());
        foreach (['http', 'http_app', 'problem_details', 'routing', 'worker'] as $foreignRoot) {
            self::assertArrayNotHasKey($foreignRoot, $config['payload']['config']);
        }
        $keys = \array_keys($config['payload']);
        \sort($keys, \SORT_STRING);
        self::assertSame(CompiledConfigBuilder::PAYLOAD_KEYS, $keys);

        foreach ([$manifest['payload'], $config['payload']] as $payload) {
            $bytes = \json_encode($payload, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
            foreach (
                [
                    $this->root,
                    'projectModulePlans',
                    ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROJECT_TARGETS,
                    ContainerGraphCompletenessValidator::PARAM_CONSOLE_SERVICE_ORIGINS,
                    ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROVIDER_PLAN,
                    RoutingConsoleServiceProvider::class,
                    HttpConsoleServiceProvider::class,
                ] as $forbidden
            ) {
                $encoded = \json_encode($forbidden, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
                self::assertStringNotContainsString(\substr($encoded, 1, -1), $bytes);
            }
            self::assertStringNotContainsString('__set_state', \var_export($payload, true));
        }

        $before = \file_get_contents($generation->containerPath());
        $this->compile($ops, 'console', $id);
        self::assertSame($before, \file_get_contents($generation->containerPath()));
        self::assertSame('clean', $ops->verifyCache($request)->data()['state']);
        foreach (['api', 'web', 'worker'] as $target) {
            self::assertDirectoryDoesNotExist($this->root . '/var/cache/' . $target);
        }
    }

    public static function projectTargetCombinations(): iterable
    {
        $targets = ['api', 'console', 'web', 'worker'];
        for ($mask = 1; $mask < 16; ++$mask) {
            $selected = [];
            foreach ($targets as $index => $target) {
                if (($mask & (1 << $index)) !== 0) {
                    $selected[] = $target;
                }
            }

            yield \implode('-', $selected) => [$selected];
        }
    }

    public function testNonConsoleArtifactBootNeverReceivesCommandContributions(): void
    {
        $this->configure(['api', 'web', 'worker']);
        foreach (['api', 'web'] as $target) {
            ArtifactPipelineTestSupport::writePhpReturn(
                $this->root . '/apps/' . $target . '/config/http.php',
                ['factory' => 'nyholm'],
            );
        }
        // The actual Hybrid Worker runtime is selected, but startup resources
        // and task services are neither resolved nor required to boot artifacts.
        $source = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($this->root));
        self::assertInstanceOf(Container::class, $source);
        $ops = $source->get(KernelOpsInterface::class);

        foreach ([AppTarget::Api, AppTarget::Web, AppTarget::Worker] as $target) {
            $hash = $ops->hashConfig(new KernelOpsRequest($target->value));
            self::assertSame('success', $hash->outcome(), (string) $hash->reason());
            $generation = $this->compile($ops, $target->value, $hash->data()['generation_id']);
            $compiled = $this->bootArtifact($target);
            self::assertSame($target->value, $compiled->get(ModulePlan::class)->app());
            self::assertFalse($compiled->get(ModulePlan::class)->hasEnabledModule('platform.cli'));
            self::assertTrue(
                $compiled->get(ModulePlan::class)->hasEnabledModule(
                    $target === AppTarget::Worker ? 'platform.worker' : 'platform.routing',
                ),
            );
            self::assertSame([], self::tags($compiled));
            self::assertNotContains(CommandAvailabilityContextInterface::class, $compiled->serviceIds());
            foreach (\array_keys(self::tags($source)) as $id) {
                self::assertNotContains($id, $compiled->serviceIds());
            }
            $payload = ArtifactPipelineTestSupport::readArtifactEnvelope($generation->containerPath())['payload'];
            self::assertArrayNotHasKey(ReservedTags::CLI_COMMAND, $payload['tags']);
            self::assertArrayNotHasKey(
                ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROVIDER_PLAN,
                $payload['parameters'],
            );
        }
        self::assertDirectoryDoesNotExist($this->root . '/var/cache/console');
    }

    public function testProtectedAvailabilityBindingAndRawCallableRemainRejected(): void
    {
        $this->configure(['web']);
        $source = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($this->root));
        $ops = $source->get(KernelOpsInterface::class);
        $request = new KernelOpsRequest('console');

        ArtifactPipelineTestSupport::writePhpReturn($this->root . '/apps/providers.php', [
            'console' => [ConsoleParityProtectedProvider::class],
        ]);
        try {
            new KernelOpsHostBooter()->boot(new KernelOpsHostInput($this->root));
            self::fail('A protected availability binding must not be replaced.');
        } catch (KernelOpsFailedException $exception) {
            self::assertSame(KernelOpsFailedException::REASON_DEFINITION_INVALID, $exception->reason());
        }
        $rejected = $ops->compileConfig($request);
        self::assertSame(ContainerDefinitionInvalidException::REASON_DEFINITION_INVALID, $rejected->reason());

        ArtifactPipelineTestSupport::writePhpReturn($this->root . '/apps/providers.php', [
            'console' => [ConsoleParityCallableProvider::class],
        ]);
        $rejected = $ops->compileConfig($request);
        self::assertSame(ContainerCompileFailedException::REASON_CALLABLE_DEFINITION, $rejected->reason());
        self::assertDirectoryDoesNotExist($this->root . '/var/cache/console/generations');
    }

    private function configure(array $activeTargets): void
    {
        ArtifactPipelineTestSupport::writePhpReturn($this->root . '/config/app.php', [
            'appEnv' => 'local',
            'preset' => 'hybrid',
            'activeTargets' => $activeTargets,
        ]);
    }

    private function compile(KernelOpsInterface $ops, string $target, string $id): ArtifactGeneration
    {
        $result = $ops->compileConfig(new KernelOpsRequest($target));
        self::assertSame('success', $result->outcome(), (string) $result->reason());
        self::assertSame($id, $result->data()['generation_id']);

        $generation = new ArtifactGenerationPathResolver()->generation(
            $this->root . '/var/cache/' . $target,
            ArtifactGenerationId::fromString($id),
        );
        foreach (
            [
                $generation->containerPath(),
                $generation->configPath(),
                $generation->moduleManifestPath(),
            ] as $path
        ) {
            self::assertSame($id, ArtifactPipelineTestSupport::readArtifactEnvelope($path)['_meta']['fingerprint']);
        }

        return $generation;
    }

    private function bootArtifact(AppTarget $target): Container
    {
        $container = new ArtifactRuntimeBooter()->boot(
            new ArtifactRuntimeInputResolver()->resolve(new BootstrapInput($this->root, $target)),
        );
        self::assertInstanceOf(Container::class, $container);

        return $container;
    }

    private static function tags(Container $container): array
    {
        $tags = [];
        foreach ($container->get(TagRegistry::class)->all(ReservedTags::CLI_COMMAND) as $tag) {
            $tags[$tag->id()] = [$tag->priority(), $tag->meta()];
        }

        return $tags;
    }

    private static function descriptors(Container $container): array
    {
        $descriptors = [];
        foreach ($container->get(CommandCatalog::class)->descriptors() as $name => $descriptor) {
            $descriptors[$name] = [
                $descriptor->serviceId(),
                $descriptor->summary(),
                $descriptor->group(),
                $descriptor->hidden(),
                $descriptor->arguments(),
                $descriptor->options(),
                $descriptor->scope()->toArray(),
                $descriptor->effectiveTargets(),
                $descriptor->owner(),
                $descriptor->executionKind(),
            ];
        }

        return $descriptors;
    }
}

final class ConsoleParityProtectedProvider implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $definitions->classService(CommandAvailabilityContextInterface::class, \stdClass::class);
    }
}

final class ConsoleParityCallableProvider implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $definitions->classService('fixture.console.callable', \stdClass::class, [[self::class, 'make']]);
    }

    public static function make(): object
    {
        return new \stdClass();
    }
}
