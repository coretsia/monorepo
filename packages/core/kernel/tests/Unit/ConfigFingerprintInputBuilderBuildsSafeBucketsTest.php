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

namespace Coretsia\Kernel\Tests\Unit;

use Coretsia\Contracts\Config\ConfigSourceType;
use Coretsia\Contracts\Config\ConfigValidationResult;
use Coretsia\Contracts\Config\ConfigValueSource;
use Coretsia\Contracts\Env\EnvRepositoryInterface;
use Coretsia\Contracts\Env\EnvValue;
use Coretsia\Foundation\Serialization\StableJsonEncoder;
use Coretsia\Kernel\Artifacts\Builders\CompiledConfigBuilder;
use Coretsia\Kernel\Artifacts\Fingerprint\ConfigFingerprintInputBuilder;
use Coretsia\Kernel\Artifacts\Fingerprint\ContainerGraphFingerprintBucketBuilder;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\BootstrapConfig;
use Coretsia\Kernel\Boot\BootstrapEnvSourcePolicy;
use Coretsia\Kernel\Config\Source\ConfigSourceSet;
use Coretsia\Kernel\Container\Definition\DefinitionGraph;
use Coretsia\Kernel\Container\Definition\ServiceDefinition;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ResolvedModuleOverrides;
use PHPUnit\Framework\TestCase;

final class ConfigFingerprintInputBuilderBuildsSafeBucketsTest extends TestCase
{
    public function testIncludesDeclaredSourceCandidatesAsLogicalIdsAndRepresentsMissingAsFalse(): void
    {
        $input = self::buildInput();

        self::assertSame(
            'core/kernel/config/defaults/kernel',
            $input['sourceCandidates']['package_config'][0]['sourceId'],
        );

        self::assertSame(
            'false',
            $input['sourceCandidates']['package_config'][0]['exists'],
        );

        self::assertSame(
            'config/kernel.php',
            $input['sourceCandidates']['package_config'][0]['path'],
        );

        self::assertSame(
            'core/kernel',
            $input['sourceCandidates']['package_config'][0]['packageId'],
        );

        self::assertSame(
            1,
            $input['observabilityMetadata']['sourceCandidateCounts']['package_config'],
        );

        self::assertSame(
            1,
            $input['observabilityMetadata']['missingCandidateCounts']['package_config'],
        );
    }

    public function testIncludesUserOwnedRootsAsUnvalidatedWhenNoRulesExist(): void
    {
        $input = self::buildInput();

        self::assertSame(
            [
                [
                    'ownership' => 'user_owned',
                    'root' => 'custom',
                    'validation' => 'unvalidated',
                ],
            ],
            $input['compiledConfig']['validationSubjects']['unvalidated'],
        );

        self::assertContains(
            'custom',
            $input['compiledConfig']['roots'],
        );

        self::assertArrayHasKey(
            'custom.enabled',
            $input['compiledConfig']['valueFingerprints'],
        );
    }

    public function testIncludesExactCanonicalConfigArtifactPayloadKeys(): void
    {
        $expected = [
            'appEnv',
            'config',
            'configSourceFiles',
            'envOverlayMappings',
            'owners',
            'sources',
            'validation',
            'validationSubjects',
        ];

        $input = self::buildInput();

        self::assertSame($expected, CompiledConfigBuilder::PAYLOAD_KEYS);
        self::assertSame($expected, $input['compiledConfig']['payloadKeys']);
        self::assertSame($expected, self::buildInput()['compiledConfig']['payloadKeys']);
        self::assertSame('local', $input['bootstrap']['appEnv']);
    }

    public function testIncludesModulePlanIdentity(): void
    {
        $input = self::buildInput();

        self::assertSame(1, $input['modulePlan']['schemaVersion']);
        self::assertSame(0, $input['modulePlan']['moduleCount']);
        self::assertSame(0, $input['modulePlan']['enabledModuleCount']);
        self::assertSame(0, $input['modulePlan']['excludedModuleCount']);
        self::assertArrayNotHasKey('warningCount', $input['modulePlan']);

        self::assertIsString($input['modulePlan']['hash']);
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $input['modulePlan']['hash']);
    }

    public function testIncludesSafeContainerGraphBucketAndObservabilityBucketName(): void
    {
        $input = self::buildInput();
        $graph = self::containerGraph();

        self::assertSame(
            [
                'aliasCount' => 1,
                'parameterCount' => 1,
                'schemaVersion' => ContainerGraphFingerprintBucketBuilder::SCHEMA_VERSION,
                'serviceCount' => 2,
                'sha256' => \hash(
                    'sha256',
                    StableJsonEncoder::encodeStable(
                        $graph->toArray(),
                    ),
                ),
                'tagCount' => 1,
            ],
            $input['containerGraph'],
        );

        self::assertContains(
            'containerGraph',
            $input['observabilityMetadata']['bucketNames'],
        );
    }

    public function testDoesNotIncludeRawConfigOrEnvValues(): void
    {
        $input = self::buildInput();
        $encoded = \json_encode($input, \JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString('raw-config-secret-value', $encoded);
        self::assertStringNotContainsString('raw-custom-secret-value', $encoded);
        self::assertStringNotContainsString('raw-env-secret-value', $encoded);
        self::assertStringNotContainsString('/private/absolute/path', $encoded);
    }

    /**
     * @return array<string, mixed>
     */
    private static function buildInput(): array
    {
        $builder = new ConfigFingerprintInputBuilder(
            containerGraphBucketBuilder: new ContainerGraphFingerprintBucketBuilder(),
        );

        $configSources = new ConfigSourceSet(
            packageDefaultSources: [
                [
                    'root' => 'kernel',
                    'packageId' => 'core/kernel',
                    'moduleId' => 'core.kernel',
                    'path' => 'config/kernel.php',
                    'filesystemPath' => self::missingPath('kernel-default.php'),
                    'sourceId' => 'core/kernel/config/defaults/kernel',
                    'precedence' => 10,
                ],
            ],
            packageRuleSources: [],
            splitRoots: [
                'custom',
                'kernel',
            ],
            explicitRuleSources: [],
            explicitEnvOverlayMappings: [],
            modePresetSourceCandidates: [],
        );

        return $builder->build(
            bootstrapConfig: self::bootstrapConfig(),
            modulePlan: self::modulePlan(),
            containerGraph: self::containerGraph(),
            env: self::envRepository(),
            kernelConfig: self::kernelConfig(),
            compiledConfig: self::compiledConfig(),
            configSources: $configSources,
        );
    }

    private static function containerGraph(): DefinitionGraph
    {
        return DefinitionGraph::empty()
            ->withService(
                ServiceDefinition::class(
                    id: 'kernel.test.graph.alpha',
                    class: \stdClass::class,
                ),
            )
            ->withService(
                ServiceDefinition::class(
                    id: 'kernel.test.graph.beta',
                    class: \ArrayObject::class,
                ),
            )
            ->withAlias(
                alias: 'kernel.test.graph.alias',
                serviceId: 'kernel.test.graph.alpha',
            )
            ->withParameter(
                name: 'kernel.test.graph.parameter',
                value: 'safe-value',
            )
            ->withTag(
                tag: 'kernel.test.graph',
                serviceId: 'kernel.test.graph.alpha',
                priority: 25,
            );
    }

    private static function bootstrapConfig(): BootstrapConfig
    {
        return new BootstrapConfig(
            appEnv: 'local',
            preset: 'micro',
            debug: false,
            artifactsCacheDir: 'var/cache',
            envSourcePolicy: BootstrapEnvSourcePolicy::StrictDotenv,
            appTarget: AppTarget::Api,
            applicationRoot: self::applicationRoot(),
            moduleOverrides: new ResolvedModuleOverrides([], []),
        );
    }

    private static function modulePlan(): ModulePlan
    {
        return new ModulePlan(
            app: 'api',
            enabled: [],
            excluded: [],
            topologicalOrder: [],
            modules: [],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function kernelConfig(): array
    {
        return [
            'env' => [
                'dotenv' => [
                    'files' => [
                        '.env',
                        '.env.local',
                        '.env.<env>',
                    ],
                ],
            ],
            'fingerprint' => [
                'application_ignore_prefixes' => [
                    'var/cache',
                    'var/maintenance',
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function compiledConfig(): array
    {
        return [
            'config' => [
                'custom' => [
                    'enabled' => true,
                    'secret' => 'raw-custom-secret-value',
                ],
                'kernel' => [
                    'safe' => 'raw-config-secret-value',
                ],
            ],
            'sources' => [
                new ConfigValueSource(
                    type: ConfigSourceType::PackageDefault,
                    root: 'kernel',
                    sourceId: 'core/kernel/config/defaults/kernel',
                    path: 'config/kernel.php',
                    keyPath: 'kernel.safe',
                    directive: null,
                    precedence: 10,
                    redacted: false,
                    meta: [
                        'hash' => \str_repeat('a', 64),
                        'length' => 123,
                    ],
                ),
            ],
            'owners' => [],
            'envOverlayMappings' => [
                [
                    'env' => 'KERNEL_SAFE',
                    'kind' => 'env_overlay',
                    'path' => 'kernel.safe',
                    'root' => 'kernel',
                    'sourceId' => 'env/KERNEL_SAFE',
                    'type' => 'string',
                ],
            ],
            'configSourceFiles' => [
                [
                    'exists' => false,
                    'kind' => 'shared',
                    'layer' => 'application_shared',
                    'path' => 'config/kernel.php',
                    'readable' => false,
                    'root' => 'kernel',
                    'sourceId' => 'application-config/application_shared/split_root_subtree/config_kernel.php',
                ],
            ],
            'validation' => ConfigValidationResult::success(),
            'validationSubjects' => [
                'unvalidated' => [
                    [
                        'ownership' => 'user_owned',
                        'root' => 'custom',
                        'validation' => 'unvalidated',
                    ],
                ],
                'validated' => [
                    [
                        'ownership' => 'ruleset_owned',
                        'root' => 'kernel',
                        'validation' => 'validated',
                    ],
                ],
            ],
        ];
    }

    private static function envRepository(): EnvRepositoryInterface
    {
        return new class () implements EnvRepositoryInterface {
            public function has(string $name): bool
            {
                return $name === 'KERNEL_SAFE';
            }

            public function get(string $name): EnvValue
            {
                throw new \LogicException('Env values must not be read by fingerprint input builder tests.');
            }

            public function all(): array
            {
                return [
                    'KERNEL_SAFE' => 'raw-env-secret-value',
                ];
            }

            public function sourceOf(string $name): ?ConfigValueSource
            {
                if ($name !== 'KERNEL_SAFE') {
                    return null;
                }

                return new ConfigValueSource(
                    type: ConfigSourceType::Env,
                    root: 'kernel',
                    sourceId: 'env/KERNEL_SAFE',
                    path: null,
                    keyPath: 'kernel.safe',
                    directive: null,
                    precedence: 500,
                    redacted: true,
                    meta: [
                        'source' => 'dotenv',
                    ],
                );
            }
        };
    }

    private static function applicationRoot(): string
    {
        $path = \sys_get_temp_dir() . '/coretsia-fingerprint-builder-test';

        if (!\is_dir($path)) {
            \mkdir($path, 0777, true);
        }

        return $path;
    }

    private static function missingPath(string $name): string
    {
        return self::applicationRoot() . '/missing/' . $name;
    }
}
