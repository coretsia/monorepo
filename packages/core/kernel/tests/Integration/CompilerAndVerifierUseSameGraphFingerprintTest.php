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
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationId;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationPathResolver;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\ArtifactRuntimeBooter;
use Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver;
use Coretsia\Kernel\Boot\BootstrapInput;
use Coretsia\Kernel\Container\ContainerGraphCompletenessValidator;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModuleResolution;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Kernel\Tests\Fixtures\ContainerDefinitionProviderFixture;
use Coretsia\Platform\Routing\Console\RoutesCompileCommand;
use Coretsia\Platform\Routing\Provider\RoutingConsoleServiceProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class CompilerAndVerifierUseSameGraphFingerprintTest extends TestCase
{
    private string $applicationRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->applicationRoot = ArtifactPipelineTestSupport::temporaryRoot(
            'compiler-verifier-graph-fingerprint',
        );
    }

    protected function tearDown(): void
    {
        ArtifactPipelineTestSupport::removeTree($this->applicationRoot);

        parent::tearDown();
    }

    public function testCompilerAndVerifierUseSameGraphBoundFingerprint(): void
    {
        $moduleResolution = ArtifactPipelineTestSupport::moduleResolution([
            ContainerDefinitionProviderFixture::class,
        ]);

        ArtifactPipelineTestSupport::compileArtifacts(
            testCase: $this,
            applicationRoot: $this->applicationRoot,
            config: ArtifactPipelineTestSupport::defaultConfig(),
            moduleResolution: $moduleResolution,
        );

        $expectedFingerprint = ArtifactPipelineTestSupport::fingerprintForCurrentConfig(
            testCase: $this,
            applicationRoot: $this->applicationRoot,
            moduleResolution: $moduleResolution,
        );

        self::assertSame(
            [
                $expectedFingerprint,
            ],
            \array_values(
                \array_unique(
                    self::artifactFingerprints($this->applicationRoot),
                ),
            ),
        );

        $clean = ArtifactPipelineTestSupport::verifyArtifacts(
            testCase: $this,
            applicationRoot: $this->applicationRoot,
            moduleResolution: $moduleResolution,
        );

        self::assertSame('clean', $clean['outcome']);
        self::assertTrue($clean['clean']);
        self::assertFalse($clean['dirty']);
        self::assertFalse($clean['invalid']);

        $changed = ArtifactPipelineTestSupport::verifyArtifacts(
            testCase: $this,
            applicationRoot: $this->applicationRoot,
            moduleResolution: self::alternateGraphResolution(),
        );

        self::assertSame('dirty', $changed['outcome']);
        self::assertFalse($changed['clean']);
        self::assertTrue($changed['dirty']);
        self::assertFalse($changed['invalid']);

        foreach (
            [
                'module-manifest.php',
                'config.php',
                'container.php',
            ] as $basename
        ) {
            self::assertSame(
                'fingerprint_mismatch',
                self::artifactReason(
                    artifacts: $changed['artifacts'],
                    basename: $basename,
                ),
                $basename . ' must be invalidated by the changed graph-bound fingerprint.',
            );
        }
    }

    public function testEligibleConsoleCommandOwnerTargetsParticipateInGraphBoundFingerprint(): void
    {
        ArtifactPipelineTestSupport::writePhpReturn(
            $this->applicationRoot . '/config/logging.php',
            ['driver' => 'null'],
        );

        $configPath = $this->applicationRoot . '/config/app.php';

        // Vary only the effective foreign owner participation while keeping
        // the configuration source bytes and local Console inputs unchanged.
        $GLOBALS['compilerVerifierExcludedRoutingTarget'] = 'api';

        try {
            self::assertIsInt(
                \file_put_contents(
                    $configPath,
                    <<<'PHP'
<?php

declare(strict_types=1);

return [
    'appEnv' => 'local',
    'activeTargets' => ['api', 'web'],
    'preset' => 'micro',
    'moduleOverrides' => [
        $GLOBALS['compilerVerifierExcludedRoutingTarget'] => [
            'include' => [],
            'exclude' => [
                'platform.http-app',
                'platform.routing',
            ],
        ],
    ],
];
PHP,
                ),
            );

            $source = \file_get_contents($configPath);
            self::assertIsString($source);

            $host = new KernelOpsHostBooter()->boot(
                new KernelOpsHostInput($this->applicationRoot),
            );
            self::assertRoutingAvailability($host, 'web');

            $plan = $host->get(ModulePlan::class)->toArray();
            $config = $host->get(ConfigRepositoryInterface::class)->all();

            $ops = $host->get(KernelOpsInterface::class);
            $request = new KernelOpsRequest('console');

            $hash = $ops->hashConfig($request);
            self::assertSame('success', $hash->outcome());

            $fingerprint = $hash->data()['generation_id'];
            self::assertIsString($fingerprint);
            self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $fingerprint);

            $originalGraph = $this->compileAndVerifyConsoleGeneration(
                $ops,
                $request,
                $fingerprint,
            );

            self::assertRoutingAvailability($this->bootCompiledConsole(), 'web');

            $GLOBALS['compilerVerifierExcludedRoutingTarget'] = 'web';

            self::assertSame($source, \file_get_contents($configPath));

            $changedHost = new KernelOpsHostBooter()->boot(
                new KernelOpsHostInput($this->applicationRoot),
            );
            self::assertRoutingAvailability($changedHost, 'api');

            self::assertSame($plan, $changedHost->get(ModulePlan::class)->toArray());
            self::assertSame($config, $changedHost->get(ConfigRepositoryInterface::class)->all());

            $changedHash = $ops->hashConfig($request);
            self::assertSame('success', $changedHash->outcome());

            $changedFingerprint = $changedHash->data()['generation_id'];
            self::assertIsString($changedFingerprint);
            self::assertNotSame($fingerprint, $changedFingerprint);

            $dirty = $ops->verifyCache($request);

            self::assertSame('success', $dirty->outcome());
            self::assertSame('dirty', $dirty->data()['state']);
            self::assertSame($fingerprint, $dirty->data()['current_generation_id']);
            self::assertSame($changedFingerprint, $dirty->data()['expected_generation_id']);

            foreach (['module-manifest.php', 'config.php', 'container.php'] as $basename) {
                self::assertSame(
                    'fingerprint_mismatch',
                    self::artifactReason($dirty->data()['artifacts'], $basename),
                );
            }

            // Verification must not publish the changed generation.
            self::assertRoutingAvailability($this->bootCompiledConsole(), 'web');

            $changedGraph = $this->compileAndVerifyConsoleGeneration(
                $ops,
                $request,
                $changedFingerprint,
            );

            self::assertRoutingAvailability($this->bootCompiledConsole(), 'api');

            foreach (['services', 'aliases', 'tags'] as $key) {
                self::assertSame($originalGraph[$key], $changedGraph[$key]);
            }

            $originalParameters = $originalGraph['parameters'];
            $changedParameters = $changedGraph['parameters'];

            self::assertSame(
                $originalParameters[ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROJECT_TARGETS],
                $changedParameters[ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROJECT_TARGETS],
            );

            foreach (
                [
                    ContainerGraphCompletenessValidator::PARAM_CONSOLE_SERVICE_ORIGINS,
                    ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROVIDER_PLAN,
                ] as $parameter
            ) {
                self::assertNotSame(
                    $originalParameters[$parameter],
                    $changedParameters[$parameter],
                );

                unset($originalParameters[$parameter], $changedParameters[$parameter]);
            }

            self::assertSame($originalParameters, $changedParameters);
            self::assertSame($source, \file_get_contents($configPath));
        } finally {
            unset($GLOBALS['compilerVerifierExcludedRoutingTarget']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function compileAndVerifyConsoleGeneration(
        KernelOpsInterface $ops,
        KernelOpsRequest $request,
        string $fingerprint,
    ): array {
        $compile = $ops->compileConfig($request);

        self::assertSame('success', $compile->outcome(), (string) $compile->reason());
        self::assertSame($fingerprint, $compile->data()['generation_id']);

        $generation = new ArtifactGenerationPathResolver()->generation(
            $this->applicationRoot . '/var/cache/console',
            ArtifactGenerationId::fromString($fingerprint),
        );

        foreach (
            [
                $generation->moduleManifestPath(),
                $generation->configPath(),
                $generation->containerPath(),
            ] as $path
        ) {
            $envelope = ArtifactPipelineTestSupport::readArtifactEnvelope($path);

            self::assertSame($fingerprint, $envelope['_meta']['fingerprint']);
        }

        $clean = $ops->verifyCache($request);

        self::assertSame('success', $clean->outcome());
        self::assertSame('clean', $clean->data()['state']);
        self::assertSame($fingerprint, $clean->data()['current_generation_id']);
        self::assertSame($fingerprint, $clean->data()['expected_generation_id']);

        $envelope = ArtifactPipelineTestSupport::readArtifactEnvelope(
            $generation->containerPath(),
        );

        return $envelope['payload'];
    }

    private function bootCompiledConsole(): ContainerInterface
    {
        return new ArtifactRuntimeBooter()->boot(
            new ArtifactRuntimeInputResolver()->resolve(
                new BootstrapInput($this->applicationRoot, AppTarget::Console),
            ),
        );
    }

    private static function assertRoutingAvailability(
        ContainerInterface $container,
        string $enabledTarget,
    ): void {
        $plan = $container->get(ModulePlan::class);
        $availability = $container->get(CommandAvailabilityContextInterface::class);

        self::assertSame('console', $plan->app());
        self::assertFalse($plan->hasEnabledModule('platform.routing'));
        self::assertSame(['api', 'console', 'web'], $availability->projectTargets());
        self::assertSame(
            [
                'kind' => 'contribution',
                'moduleId' => 'platform.routing',
                'providerClass' => RoutingConsoleServiceProvider::class,
                'enabledTargets' => [$enabledTarget],
            ],
            $availability->originForService(RoutesCompileCommand::class),
        );

        $tags = \array_values(
            \array_filter(
                $container->get(TagRegistry::class)->all(ReservedTags::CLI_COMMAND),
                static fn ($tag): bool => $tag->id() === RoutesCompileCommand::class,
            ),
        );

        self::assertCount(1, $tags);
        self::assertSame(0, $tags[0]->priority());
        self::assertEquals(RoutesCompileCommand::SCOPE, $tags[0]->meta()['scope']);
    }

    /**
     * @return array<string, non-empty-string>
     */
    private static function artifactFingerprints(string $applicationRoot): array
    {
        $fingerprints = [];

        foreach (
            [
                'module-manifest.php',
                'config.php',
                'container.php',
            ] as $basename
        ) {
            $envelope = ArtifactPipelineTestSupport::artifactEnvelope(
                applicationRoot: $applicationRoot,
                basename: $basename,
            );
            $header = $envelope['_meta'] ?? null;

            self::assertIsArray($header);

            $fingerprint = $header['fingerprint'] ?? null;

            self::assertIsString($fingerprint);
            self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $fingerprint);

            $fingerprints[$basename] = $fingerprint;
        }

        /** @var array<string, non-empty-string> $fingerprints */
        return $fingerprints;
    }

    /**
     * @param list<array<string, mixed>> $artifacts
     */
    private static function artifactReason(
        array $artifacts,
        string $basename,
    ): string {
        foreach ($artifacts as $artifact) {
            if (($artifact['basename'] ?? null) !== $basename) {
                continue;
            }

            $reason = $artifact['reason'] ?? null;

            if (\is_string($reason)) {
                return $reason;
            }
        }

        throw new \LogicException('compiler-verifier-artifact-result-missing');
    }

    private static function alternateGraphResolution(): ModuleResolution
    {
        return ArtifactPipelineTestSupport::moduleResolution([
            CompilerVerifierAlternateGraphProvider::class,
        ]);
    }
}

final class CompilerVerifierAlternateGraphProvider implements ContainerDefinitionProviderInterface
{
    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        $definitions->classService(
            id: CompilerVerifierAlternateGraphService::class,
            class: CompilerVerifierAlternateGraphService::class,
        );
    }
}

final class CompilerVerifierAlternateGraphService
{
}
