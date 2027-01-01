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
use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsRequest;
use Coretsia\Contracts\Kernel\Ops\OpsResult;
use Coretsia\Contracts\Module\ManifestReaderInterface;
use Coretsia\Contracts\Module\ModuleManifest;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Observability\Metrics\NoopMeter;
use Coretsia\Foundation\Observability\Tracing\NoopTracer;
use Coretsia\Foundation\Serialization\StableJsonEncoder;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Artifacts\Fingerprint\ContainerGraphFingerprintBucketBuilder;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGeneration;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationId;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationPathResolver;
use Coretsia\Kernel\Artifacts\Operation\KernelArtifactOperation;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\ArtifactRuntimeBooter;
use Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver;
use Coretsia\Kernel\Boot\BootstrapInput;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Kernel\DependencySync\Process\DependencySyncProcessRunner;
use Coretsia\Kernel\Module\ComposerInstalledMetadataProvider;
use Coretsia\Kernel\Module\ComposerManifestReader;
use Coretsia\Kernel\Module\Exception\ModuleRequiredMissingException;
use Coretsia\Kernel\Module\ModuleGraphResolver;
use Coretsia\Kernel\Module\ModuleIdSetNormalizer;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModulePlanResolver;
use Coretsia\Kernel\Module\ModuleResolutionOrchestrator;
use Coretsia\Kernel\Module\ModuleSelectionFactory;
use Coretsia\Kernel\Module\Preset\PresetNamespaceResolver;
use Coretsia\Kernel\Module\TopologicalSorter;
use Coretsia\Kernel\Ops\KernelOpsExecutionServices;
use Coretsia\Kernel\Ops\KernelOpsFacade;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Kernel\Tests\Support\ModeInfrastructureTestSupport;
use Coretsia\Platform\Cli\Application\CliApplication;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Command\ConfigHashCommand;
use Coretsia\Platform\Cli\Output\ConsoleOutputWriter;
use Coretsia\Platform\Cli\Output\TerminalCapabilities;
use Coretsia\Platform\Routing\Console\RoutesCompileCommand;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

final class ConsoleContributionFingerprintTest extends TestCase
{
    public static int $bootstrapReads = 0;

    /** @var array<string, mixed> */
    public static array $bootstrap = [];

    private string $root;
    private ConsoleFingerprintManifestReader $manifestReader;

    protected function setUp(): void
    {
        $this->root = ArtifactPipelineTestSupport::temporaryRoot('console-contribution-fingerprint');
        self::$bootstrapReads = 0;
        self::$bootstrap = [
            'appEnv' => 'local',
            'preset' => 'micro',
            'activeTargets' => ['api', 'web'],
        ];
        self::assertTrue(\mkdir($this->root . '/config', 0777, true));
        self::assertIsInt(
            \file_put_contents(
                $this->root . '/config/app.php',
                '<?php ++\\' . self::class . '::$bootstrapReads; return \\' . self::class . '::$bootstrap;',
            ),
        );
        ArtifactPipelineTestSupport::writePhpReturn($this->root . '/config/logging.php', ['driver' => 'null']);
        $this->manifestReader = new ConsoleFingerprintManifestReader(
            new ComposerManifestReader(new ComposerInstalledMetadataProvider()),
        );
        $this->writeWorkflowConfig('Hash the selected target.');
    }

    protected function tearDown(): void
    {
        self::$bootstrapReads = 0;
        self::$bootstrap = [];
        ArtifactPipelineTestSupport::removeTree($this->root);
    }

    public function testCanonicalWorkflowAndPresentationMapSourcePathsAndGenerationIdentity(): void
    {
        $host = $this->host();
        $ops = $this->countedOps($host);
        self::assertSame(
            'Hash the selected target.',
            $host->get(CommandCatalog::class)->require('config:hash')->summary(),
        );

        $id = $this->hash($ops);
        self::assertDirectoryDoesNotExist($this->root . '/var/cache');
        $generation = $this->publish($ops, $id);
        $config = ArtifactPipelineTestSupport::readArtifactEnvelope($generation->configPath())['payload'];
        $paths = \array_column($config['sources'], 'keyPath');

        self::assertContains('cli.workflows.definitions.prepare-web.summary', $paths);
        self::assertContains('cli.workflows.definitions.prepare-api.summary', $paths);
        self::assertContains('cli.commands.overrides.<key>.summary', $paths);
        self::assertNotContains('cli.commands.overrides.config:hash.summary', $paths);

        $graph = ArtifactPipelineTestSupport::readArtifactEnvelope($generation->containerPath())['payload'];
        self::assertArrayNotHasKey(ConfigHashCommand::class, $graph['services']);
        self::assertNull($this->compiled()->get(CommandCatalog::class)->find('config:hash'));

        $before = self::generationBytes($generation);
        self::assertSame($id, $this->hash($ops));
        $this->publish($ops, $id);
        self::assertSame($before, self::generationBytes($generation));
        self::assertSame($id, $this->cli(['config:hash', '--target=console'])['data']['generation_id']);
        self::assertSame($id, $this->cli(['config:compile', '--target=console'])['data']['generation_id']);
        $verified = $this->cli(['cache:verify', '--target=console'])['data'];
        self::assertSame('clean', $verified['state']);
        self::assertSame($id, $verified['expected_generation_id']);
        self::assertSame($id, $verified['current_generation_id']);
        self::assertSame($before, self::generationBytes($generation));

        $this->writeWorkflowConfig('Calculate the selected target fingerprint.');
        $changed = $this->hash($ops);
        self::assertNotSame($id, $changed);
        $this->assertVerification($ops, 'dirty', $id, $changed);
        $newGeneration = $this->publish($ops, $changed);
        $changedGraph = ArtifactPipelineTestSupport::readArtifactEnvelope($newGeneration->containerPath())['payload'];
        self::assertArrayNotHasKey(ConfigHashCommand::class, $changedGraph['services']);
        self::assertSame($graph, $changedGraph);
    }

    public function testMembershipOwnerTargetsAndProviderOrderChangeCanonicalGraphWithoutChangingServiceIds(): void
    {
        ArtifactPipelineTestSupport::writePhpReturn($this->root . '/apps/providers.php', [
            'console' => [ConsoleFingerprintFirstProvider::class, ConsoleFingerprintSecondProvider::class],
        ]);
        $ops = $this->countedOps($this->host());
        $id = $this->hash($ops);
        $generation = $this->publish($ops, $id);
        $before = $this->graphIdentity($this->host());
        $original = ArtifactPipelineTestSupport::readArtifactEnvelope($generation->containerPath())['payload'];
        self::assertSame($before, \hash('sha256', StableJsonEncoder::encodeStable(self::canonicalGraph($original))));

        $changes = [
            static function (): void {
                self::$bootstrap['activeTargets'][] = 'worker';
            },
            static function (): void {
                self::$bootstrap['moduleOverrides']['api']['exclude'] = ['platform.http-app', 'platform.routing'];
            },
            function (): void {
                ArtifactPipelineTestSupport::writePhpReturn($this->root . '/apps/providers.php', [
                    'console' => [ConsoleFingerprintSecondProvider::class, ConsoleFingerprintFirstProvider::class],
                ]);
            },
        ];

        foreach ($changes as $change) {
            $change();
            $next = $this->hash($ops);
            $identity = $this->graphIdentity($this->host());
            self::assertNotSame($before, $identity);
            self::assertNotSame($id, $next);
            $this->assertVerification($ops, 'dirty', $id, $next);
            $generation = $this->publish($ops, $next);
            $graph = ArtifactPipelineTestSupport::readArtifactEnvelope($generation->containerPath())['payload'];
            self::assertSame($identity, \hash('sha256', StableJsonEncoder::encodeStable(self::canonicalGraph($graph))));
            self::assertSame($original['services'], $graph['services']);
            self::assertSame($original['aliases'], $graph['aliases']);
            self::assertSame($original['tags'], $graph['tags']);
            $id = $next;
            $before = $identity;
        }

        $catalog = $this->compiled()->get(CommandCatalog::class);
        self::assertSame(['web'], $catalog->require(RoutesCompileCommand::NAME)->effectiveTargets());
        self::assertSame(
            ['api', 'console', 'web', 'worker'],
            $this->compiled()->get(CommandAvailabilityContextInterface::class)->projectTargets(),
        );
    }

    public function testFailedDestinationPlansChangeOnlyTheirSuccessfulContributionProjection(): void
    {
        self::$bootstrap['activeTargets'][] = 'worker';
        $this->installForeignReadProbes();
        $ops = $this->countedOps($this->host());
        $workerHash = $this->attempt($ops, 'hashConfig', 'worker')->data()['generation_id'];
        $id = $this->hash($ops);
        $this->publish($ops, $id);
        $this->assertRouting($this->compiled(), ['api', 'web']);

        self::$bootstrap['moduleOverrides']['api']['include'] = ['fixture.missing-module'];
        $this->assertRouting($this->host(), ['web']);
        $groups = $this->cli(['list'])['groups'];
        $commands = \array_column(\array_merge(...\array_values($groups)), null, 'name');
        self::assertSame(['web'], $commands['routes:compile']['targets']);
        $changed = $this->hash($ops);
        self::assertNotSame($id, $changed);
        $this->assertVerification($ops, 'dirty', $id, $changed);
        $this->publish($ops, $changed);
        self::assertSame($changed, $this->cli(['config:hash', '--target=console'])['data']['generation_id']);
        self::assertSame($changed, $this->cli(['config:compile', '--target=console'])['data']['generation_id']);
        self::assertSame('clean', $this->cli(['cache:verify', '--target=console'])['data']['state']);
        $this->assertRouting($this->compiled(), ['web']);
        self::assertSame($workerHash, $this->attempt($ops, 'hashConfig', 'worker')->data()['generation_id']);
        $diagnostic = $this->attempt($ops, 'debugModules', 'api', success: false);
        self::assertSame(ModuleRequiredMissingException::REASON_SELECTED_ROOT_MODULE_MISSING, $diagnostic->reason());

        // Another expected failure of the already omitted target has the
        // same canonical Console graph inputs and unchanged source bytes.
        self::$bootstrap['moduleOverrides']['api']['include'] = ['fixture.other-missing-module'];
        $this->assertRouting($this->host(), ['web']);
        self::assertSame($changed, $this->hash($ops));
        $this->assertVerification($ops, 'clean', $changed, $changed);

        unset(self::$bootstrap['moduleOverrides']);
        $this->assertRouting($this->host(), ['api', 'web']);
        self::assertSame($id, $this->hash($ops));
        $this->assertVerification($ops, 'dirty', $changed, $id);
        $this->publish($ops, $id);
        $this->assertRouting($this->compiled(), ['api', 'web']);

        foreach (['api', 'web'] as $target) {
            $artifactRoot = $this->root . '/var/cache/' . $target;
            $path = new ArtifactGenerationPathResolver()->currentPath($artifactRoot);
            self::assertSame('foreign-generation-sentinel', \file_get_contents($path));
            self::assertSame(['.', '..', 'current'], \scandir($artifactRoot));
        }
        self::assertSame(
            ['.', '..', 'api', 'console', 'web'],
            \scandir($this->root . '/var/cache'),
        );
        self::assertFileDoesNotExist($this->root . '/foreign-phase-b-read');
        self::assertDirectoryDoesNotExist($this->root . '/var/cache/worker');
    }

    public function testValidStaticScopeChangeAltersGraphWithSameServiceIdentitiesAcrossFreshProcesses(): void
    {
        // Typed command constants cannot be redefined in one PHP runtime.
        ArtifactPipelineTestSupport::writePhpReturn($this->root . '/config/app.php', [
            'preset' => 'micro',
            'activeTargets' => ['web'],
        ]);
        ArtifactPipelineTestSupport::writePhpReturn($this->root . '/apps/providers.php', [
            'console' => ['Fixture\\ConsoleFingerprint\\Provider'],
        ]);
        $script = $this->root . '/scope-probe.php';
        $autoload = \var_export(\dirname(__DIR__, 5) . '/vendor/autoload.php', true);
        self::assertIsInt(
            \file_put_contents($script, '<?php namespace { require ' . $autoload . '; }' . "\n" . self::scopeProbe()),
        );

        $before = $this->runScopeProbe($script, 'console');
        $after = $this->runScopeProbe($script, 'project');
        self::assertSame([], $after['targets']);
        self::assertSame(['console'], $before['targets']);
        self::assertSame('dirty', $after['previousState']);
        self::assertSame($before['id'], $after['previousId']);
        self::assertNotSame($before['id'], $after['id']);
        self::assertNotSame($before['graphHash'], $after['graphHash']);
        self::assertSame($before['services'], $after['services']);
    }

    private function writeWorkflowConfig(string $summary): void
    {
        $config = require \dirname(__DIR__, 5) . '/packages/applications/skeleton/apps/console/config/cli.php';
        $config['commands']['overrides']['config:hash'] = ['summary' => $summary];
        ArtifactPipelineTestSupport::writePhpReturn($this->root . '/apps/console/config/cli.php', $config);
    }

    private function host(): ContainerInterface
    {
        return new KernelOpsHostBooter()->boot(new KernelOpsHostInput($this->root));
    }

    private function compiled(): ContainerInterface
    {
        return new ArtifactRuntimeBooter()->boot(
            new ArtifactRuntimeInputResolver()->resolve(new BootstrapInput($this->root, AppTarget::Console)),
        );
    }

    private function cli(array $arguments): array
    {
        $stdout = \fopen('php://memory', 'w+b');
        $stderr = \fopen('php://memory', 'w+b');
        self::assertIsResource($stdout);
        self::assertIsResource($stderr);

        try {
            $application = $this->host()->get(CliApplication::class);
            $exit = $application->run(
                ['coretsia', ...$arguments, '--format=json'],
                new TerminalCapabilities(false, false),
                new ConsoleOutputWriter($stdout, $stderr),
            );
            \rewind($stdout);
            \rewind($stderr);
            $output = \stream_get_contents($stdout);
            self::assertIsString($output);
            self::assertSame(0, $exit, $output . \stream_get_contents($stderr));
            $document = \json_decode($output, true, 512, \JSON_THROW_ON_ERROR);
            self::assertSame('coretsia.cli-output@1', $document['schema']);
            self::assertSame($arguments[0], $document['meta']['command']);
            self::assertSame('success', $document['meta']['outcome']);
            self::assertCount(1, $document['data']['records']);

            return $document['data']['records'][0]['payload'];
        } finally {
            \fclose($stdout);
            \fclose($stderr);
        }
    }

    private function countedOps(ContainerInterface $host): KernelOpsInterface
    {
        $execution = $host->get(KernelOpsExecutionServices::class);
        $orchestrator = new ModuleResolutionOrchestrator(
            presetLoaderFactory: ModeInfrastructureTestSupport::factory(\dirname(__DIR__, 2)),
            presetNamespaceResolver: new PresetNamespaceResolver(),
            moduleSelectionFactory: new ModuleSelectionFactory(new ModuleIdSetNormalizer()),
            manifestReader: $this->manifestReader,
            modulePlanResolver: new ModulePlanResolver(new ModuleGraphResolver(new TopologicalSorter())),
            tracer: new NoopTracer(),
            meter: new NoopMeter(),
            stopwatch: new Stopwatch(),
            logger: new NullLogger(),
            modulesConfig: $execution->kernelConfig()['modules'],
        );

        // Reuse real host-wired services and substitute only a delegating
        // manifest reader in both operation entrypoints.
        $artifactOperation = self::withDependencies($execution->kernelArtifactOperation(), [
            'moduleResolutionOrchestrator' => $orchestrator,
        ]);
        self::assertInstanceOf(KernelArtifactOperation::class, $artifactOperation);
        $ops = self::withDependencies($host->get(KernelOpsInterface::class), [
            'moduleResolutionOrchestrator' => $orchestrator,
            'kernelArtifactOperation' => $artifactOperation,
        ]);
        self::assertInstanceOf(KernelOpsFacade::class, $ops);

        return $ops;
    }

    private static function withDependencies(object $service, array $replacements): object
    {
        $reflection = new \ReflectionClass($service);
        $constructor = $reflection->getConstructor();
        self::assertNotNull($constructor);
        $arguments = [];
        foreach ($constructor->getParameters() as $parameter) {
            $name = $parameter->getName();
            $arguments[] = $replacements[$name] ?? $reflection->getProperty($name)->getValue($service);
        }

        return $reflection->newInstanceArgs($arguments);
    }

    private function attempt(
        KernelOpsInterface $ops,
        string $operation,
        string $target = 'console',
        bool $success = true,
    ): OpsResult {
        self::$bootstrapReads = 0;
        $this->manifestReader->reads = 0;
        $result = $ops->{$operation}(new KernelOpsRequest($target));
        self::assertSame(1, self::$bootstrapReads, $operation);
        self::assertSame(1, $this->manifestReader->reads, $operation);
        if ($success) {
            self::assertSame('success', $result->outcome(), (string) $result->reason());
        } else {
            self::assertNotSame('success', $result->outcome());
        }

        return $result;
    }

    private function hash(KernelOpsInterface $ops): string
    {
        $id = $this->attempt($ops, 'hashConfig')->data()['generation_id'];
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $id);

        return $id;
    }

    private function publish(KernelOpsInterface $ops, string $expected): ArtifactGeneration
    {
        $compiled = $this->attempt($ops, 'compileConfig');
        self::assertSame($expected, $compiled->data()['generation_id']);
        $this->assertVerification($ops, 'clean', $expected, $expected);
        $generation = new ArtifactGenerationPathResolver()->generation(
            $this->root . '/var/cache/console',
            ArtifactGenerationId::fromString($expected),
        );
        foreach (
            [
                $generation->moduleManifestPath(),
                $generation->configPath(),
                $generation->containerPath(),
            ] as $path
        ) {
            self::assertSame(
                $expected,
                ArtifactPipelineTestSupport::readArtifactEnvelope($path)['_meta']['fingerprint'],
            );
        }
        $files = \scandir($generation->generationDirectory());
        self::assertSame(
            ['.', '..', 'config.php', 'container.php', 'generation-manifest.php', 'module-manifest.php'],
            $files,
        );
        self::assertSame(
            ['.', '..', 'current', 'generation.lock', 'generations'],
            \scandir($this->root . '/var/cache/console'),
        );
        self::assertInstanceOf(
            ConsoleCommandAvailabilityContext::class,
            $this->compiled()->get(CommandAvailabilityContextInterface::class),
        );

        return $generation;
    }

    private function assertVerification(KernelOpsInterface $ops, string $state, string $current, string $expected): void
    {
        $verify = $this->attempt($ops, 'verifyCache');
        self::assertSame($state, $verify->data()['state']);
        self::assertSame($current, $verify->data()['current_generation_id']);
        self::assertSame($expected, $verify->data()['expected_generation_id']);
    }

    private function graphIdentity(ContainerInterface $host): string
    {
        $execution = $host->get(KernelOpsExecutionServices::class);
        $input = new BootstrapInput($this->root, AppTarget::Console);
        $kernel = $execution->kernelConfig();
        $snapshot = $execution->bootstrapSourceResolver()->resolve($input, $kernel);
        $bootstrap = $execution->bootstrapConfigResolver()->resolve($input, $kernel, $snapshot);
        $resolution = $execution->moduleResolutionOrchestrator()->resolveForContainerComposition(
            $bootstrap,
            $snapshot,
            $execution->bootstrapConfigResolver(),
            $kernel,
        );
        $graph = $execution->runtimeContainerGraphCompiler()->compile(
            $resolution,
            $host->get(ConfigRepositoryInterface::class)->all(),
            $this->root,
        );

        return new ContainerGraphFingerprintBucketBuilder()->build($graph)['sha256'];
    }

    private static function canonicalGraph(array $payload): array
    {
        unset($payload['compiled'], $payload['kind']);

        return $payload;
    }

    private static function generationBytes(ArtifactGeneration $generation): array
    {
        $bytes = [];
        foreach (
            [
                $generation->moduleManifestPath(),
                $generation->configPath(),
                $generation->containerPath(),
                $generation->generationManifestPath(),
            ] as $path
        ) {
            $bytes[$path] = \file_get_contents($path);
            self::assertIsString($bytes[$path]);
        }

        return $bytes;
    }

    private function assertRouting(ContainerInterface $container, array $targets): void
    {
        self::assertFalse($container->get(ModulePlan::class)->hasEnabledModule('platform.routing'));
        $context = $container->get(CommandAvailabilityContextInterface::class);
        self::assertSame(['api', 'console', 'web', 'worker'], $context->projectTargets());
        self::assertSame($targets, $context->originForService(RoutesCompileCommand::class)['enabledTargets']);
        self::assertSame(
            $targets,
            $container->get(CommandCatalog::class)->require('routes:compile')->effectiveTargets(),
        );
    }

    private function installForeignReadProbes(): void
    {
        foreach (['api', 'web'] as $target) {
            $path = new ArtifactGenerationPathResolver()->currentPath($this->root . '/var/cache/' . $target);
            self::assertTrue(\mkdir(\dirname($path), 0777, true));
            self::assertIsInt(\file_put_contents($path, 'foreign-generation-sentinel'));
            $path = $this->root . '/apps/' . $target . '/config/roots.php';
            self::assertTrue(\mkdir(\dirname($path), 0777, true));
            self::assertIsInt(
                \file_put_contents(
                    $path,
                    '<?php file_put_contents(' . \var_export($this->root . '/foreign-phase-b-read', true)
                    . ', "read"); throw new \LogicException("foreign-phase-b-read");',
                ),
            );
        }
    }

    private function runScopeProbe(string $script, string $scope): array
    {
        $result = new DependencySyncProcessRunner()->runPhpScript($this->root, $script, [$scope], 60);
        self::assertFalse($result['timedOut']);
        self::assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);

        return \json_decode($result['stdout'], true, 512, \JSON_THROW_ON_ERROR);
    }

    private static function scopeProbe(): string
    {
        return <<<'PROBE'
namespace Fixture\ConsoleFingerprint {
    use Coretsia\Contracts\Cli\Command\CommandInterface;
    use Coretsia\Contracts\Cli\Input\InputInterface;
    use Coretsia\Contracts\Cli\Output\OutputInterface;
    use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
    use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
    use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
    use Coretsia\Foundation\Tag\ReservedTags;

    abstract class BaseCommand implements CommandInterface
    {
        public const string NAME = 'fixture:scope';
        public const string SUMMARY = 'Inspect a canonical command scope.';
        public const string GROUP = 'fixture';
        public const bool HIDDEN = false;
        public const array ARGUMENTS = [];
        public const array OPTIONS = [];

        public function name(): string
        {
            return self::NAME;
        }

        public function run(InputInterface $input, OutputInterface $output): int
        {
            return 0;
        }
    }

    if ($argv[1] === 'console') {
        final class Command extends BaseCommand
        {
            public const array SCOPE = ['kind' => 'console', 'targets' => [['app' => 'console']], 'selector' => null];
        }
    } else {
        final class Command extends BaseCommand
        {
            public const array SCOPE = ['kind' => 'project', 'targets' => [], 'selector' => null];
        }
    }

    final class Provider implements ContainerDefinitionProviderInterface
    {
        public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
        {
            $definitions
                ->classService(Command::class, Command::class)
                ->tag(ReservedTags::CLI_COMMAND, Command::class, meta: [
                    'name' => Command::NAME,
                    'summary' => Command::SUMMARY,
                    'group' => Command::GROUP,
                    'hidden' => Command::HIDDEN,
                    'arguments' => Command::ARGUMENTS,
                    'options' => Command::OPTIONS,
                    'scope' => Command::SCOPE,
                ]);
        }
    }
}

namespace {
    use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
    use Coretsia\Contracts\Kernel\Ops\KernelOpsRequest;
    use Coretsia\Foundation\Serialization\StableJsonEncoder;
    use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationId;
    use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationPathResolver;
    use Coretsia\Kernel\Boot\AppTarget;
    use Coretsia\Kernel\Boot\ArtifactRuntimeBooter;
    use Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver;
    use Coretsia\Kernel\Boot\BootstrapInput;
    use Coretsia\Kernel\Ops\KernelOpsHostBooter;
    use Coretsia\Kernel\Ops\KernelOpsHostInput;
    use Coretsia\Platform\Cli\Catalog\CommandCatalog;

    $root = __DIR__;
    $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));
    $ops = $host->get(KernelOpsInterface::class);
    $request = new KernelOpsRequest('console');
    $hash = $ops->hashConfig($request);
    $previous = $ops->verifyCache($request);
    $compile = $ops->compileConfig($request);
    $verify = $ops->verifyCache($request);
    $id = $hash->data()['generation_id'];

    if (
        $hash->outcome() !== 'success'
        || $compile->outcome() !== 'success'
        || $compile->data()['generation_id'] !== $id
        || $verify->data()['state'] !== 'clean'
    ) {
        throw new \RuntimeException('scope-probe-generation-invalid');
    }

    $generation = new ArtifactGenerationPathResolver()->generation(
        $root . '/var/cache/console',
        ArtifactGenerationId::fromString($id),
    );
    $graph = (require $generation->containerPath())['payload'];
    unset($graph['compiled'], $graph['kind']);
    $container = new ArtifactRuntimeBooter()->boot(
        new ArtifactRuntimeInputResolver()->resolve(new BootstrapInput($root, AppTarget::Console)),
    );
    $source = $host->get(CommandCatalog::class)->require('fixture:scope');
    $compiled = $container->get(CommandCatalog::class)->require('fixture:scope');

    if ($source->scope()->toArray() !== $compiled->scope()->toArray()) {
        throw new \RuntimeException('scope-probe-parity-invalid');
    }

    echo json_encode([
        'id' => $id,
        'previousId' => $previous->data()['current_generation_id'] ?? null,
        'previousState' => $previous->data()['state'],
        'targets' => $compiled->scope()->targets(),
        'services' => array_keys($graph['services']),
        'graphHash' => hash('sha256', StableJsonEncoder::encodeStable($graph)),
    ], JSON_THROW_ON_ERROR);
}
PROBE;
    }
}

final class ConsoleFingerprintManifestReader implements ManifestReaderInterface
{
    public int $reads = 0;

    public function __construct(private readonly ManifestReaderInterface $reader)
    {
    }

    public function read(): ModuleManifest
    {
        ++$this->reads;

        return $this->reader->read();
    }
}

final class ConsoleFingerprintFirstProvider implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $definitions->classService('fixture.fingerprint.first', \stdClass::class);
    }
}

final class ConsoleFingerprintSecondProvider implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $definitions->classService('fixture.fingerprint.second', \stdClass::class);
    }
}
