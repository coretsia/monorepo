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
use Coretsia\Contracts\Config\ConfigValidationResult;
use Coretsia\Contracts\Config\ConfigValidationViolation;
use Coretsia\Contracts\Context\ContextAccessorInterface;
use Coretsia\Contracts\Kernel\Ops\Exception\KernelOpsFailedException;
use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsRequest;
use Coretsia\Contracts\Kernel\Ops\OpsResult;
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Contracts\Observability\CorrelationIdProviderInterface;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\SpanInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Artifacts\Fingerprint\ConfigFingerprintInputBuilder;
use Coretsia\Kernel\Artifacts\Fingerprint\FingerprintCalculator;
use Coretsia\Kernel\Artifacts\Operation\KernelArtifactOperation;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\BootstrapConfigResolver;
use Coretsia\Kernel\Boot\Exception\BootstrapException;
use Coretsia\Kernel\Config\ConfigKernel;
use Coretsia\Kernel\Config\Exception\ConfigDirectiveMixedLevelException;
use Coretsia\Kernel\Config\Exception\ConfigDirectiveTypeMismatchException;
use Coretsia\Kernel\Config\Exception\ConfigInvalidException;
use Coretsia\Kernel\Config\Exception\ConfigReservedNamespaceException;
use Coretsia\Kernel\Config\Source\ConfigSourceLocationBuilder;
use Coretsia\Kernel\Container\ContainerCompiler;
use Coretsia\Kernel\Container\ContainerGraphCompletenessValidator;
use Coretsia\Kernel\Container\Exception\ContainerCompileFailedException;
use Coretsia\Kernel\Container\RuntimeContainerGraphCompiler;
use Coretsia\Kernel\Module\Exception\ModePresetNotFoundException;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModulePlanEntry;
use Coretsia\Kernel\Module\ModuleResolutionOrchestrator;
use Coretsia\Kernel\Ops\KernelOpsFacade;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Kernel\Runtime\RuntimeDiagnosticsInput;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Kernel\Tests\Support\ModeInfrastructureTestSupport;
use Coretsia\Platform\Cli\Command\CacheVerifyCommand;
use Coretsia\Platform\Cli\Command\ConfigCompileCommand;
use Coretsia\Platform\Cli\Command\ConfigHashCommand;
use Coretsia\Platform\Cli\Input\ArgvInput;
use Coretsia\Platform\Cli\Kernel\KernelOpsRequestResolver;
use Coretsia\Platform\Cli\Output\CommandOutputBuffer;
use Coretsia\Platform\Routing\Console\RoutesCommandTargetResolver;
use Coretsia\Platform\Routing\Console\RoutesCompileCommand;
use Coretsia\Platform\Routing\Console\RoutesValidateCommand;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Log\AbstractLogger;
use ReflectionClass;
use ReflectionMethod;

final class KernelOpsHandledErrorsPreserveCanonicalKernelReasonsTest extends TestCase
{
    public function testCanonicalHandledReasonsAreProjectedUnchanged(): void
    {
        $validation = ConfigValidationResult::failure([
            new ConfigValidationViolation(
                root: 'kernel',
                path: 'fixture',
                reason: 'invalid',
                expected: 'map',
                actualType: 'string',
            ),
        ]);

        $cases = [
            BootstrapException::withReason(BootstrapException::REASON_INVALID_APP_TARGET),
            ModePresetNotFoundException::forPreset('missing-safe-preset'),
            ConfigInvalidException::withReason(ConfigInvalidException::REASON_SOURCE_INVALID),
            ConfigReservedNamespaceException::withReason(
                ConfigReservedNamespaceException::REASON_RESERVED_NAMESPACE_USED,
            ),
            ConfigDirectiveMixedLevelException::withReason(
                ConfigDirectiveMixedLevelException::REASON_DIRECTIVE_MIXED_LEVEL,
            ),
            ConfigDirectiveTypeMismatchException::mergeDirectiveValueMustBeMap('kernel.fixture'),
            ConfigInvalidException::fromValidationResult($validation),
            ContainerDefinitionInvalidException::withReason(
                ContainerDefinitionInvalidException::REASON_PROVIDER_INVALID,
            ),
            ContainerDefinitionInvalidException::withReason(
                ContainerDefinitionInvalidException::REASON_DEFINITION_INVALID,
            ),
            ContainerDefinitionInvalidException::withReason(
                ContainerDefinitionInvalidException::REASON_REFERENCE_INVALID,
            ),
            ContainerDefinitionInvalidException::withReason(
                ContainerDefinitionInvalidException::REASON_REQUIRED_SERVICE_INVALID,
            ),
            ContainerCompileFailedException::withReason(
                ContainerCompileFailedException::REASON_GRAPH_INVALID,
            ),
        ];

        $handledReason = new ReflectionMethod(KernelOpsFacade::class, 'handledReason');

        foreach ($cases as $exception) {
            self::assertSame(
                $exception->reason(),
                $handledReason->invoke(null, $exception),
            );
        }

        self::assertSame(
            ConfigInvalidException::REASON_VALIDATION_FAILED,
            ConfigInvalidException::fromValidationResult($validation)->reason(),
        );
    }

    public function testModuleFailureBeforePresetEligibilityOmitsRejectedPresetFromResultAndFacadeTelemetry(): void
    {
        $tracer = new KernelOpsHandledReasonTracer();
        $meter = new KernelOpsHandledReasonMeter();
        $logger = new KernelOpsHandledReasonLogger();
        $facade = self::facade($tracer, $meter, $logger);
        $candidate = 'rejected-preset-candidate';

        $result = self::execute(
            facade: $facade,
            operation: 'modules.debug',
            callback: static function () use ($candidate): OpsResult {
                throw ModePresetNotFoundException::forPreset($candidate);
            },
        );

        self::assertSame('handled_error', $result->outcome());
        self::assertSame(ModePresetNotFoundException::REASON_PRESET_NOT_FOUND, $result->reason());
        self::assertSame('console', $result->appTarget());
        self::assertNull($result->preset());
        self::assertSame([], $result->data());

        $surface = \var_export(
            [
                'result' => $result->data(),
                'logs' => $logger->records,
                'spans' => $tracer->spans,
                'metrics' => [$meter->increments, $meter->observations],
            ],
            true,
        );

        self::assertStringNotContainsString($candidate, $surface);

        self::assertCount(1, $tracer->spans);
        self::assertArrayNotHasKey('preset', $tracer->spans[0]->attributes);

        self::assertCount(1, $logger->records);
        self::assertArrayNotHasKey('preset', $logger->records[0]['context']);
    }

    public function testModuleResolutionBoundaryRethrowsCanonicalFailureAndKeepsSafeLogging(): void
    {
        $source = self::moduleResolutionSource();

        self::assertMatchesRegularExpression(
            '/catch\s*\(ModuleResolutionException\s+\$exception\).*?' .
            '\$this->logResolutionFailure\(\s*\$exception,\s*\$bootstrapConfig,\s*\);.*?' .
            'throw\s+\$exception;/s',
            $source,
        );
        self::assertStringContainsString(
            "'reason' => \$exception->reason()",
            $source,
        );
        self::assertStringContainsString(
            "'presetName' => self::safePresetNameForLog(\$bootstrapConfig->preset())",
            $source,
        );
        self::assertStringNotContainsString('$exception->getMessage()', $source);
        self::assertStringNotContainsString('$exception->getPrevious()', $source);
    }

    public function testHandledErrorResultDoesNotExposeExceptionInternals(): void
    {
        $absolutePath = \DIRECTORY_SEPARATOR === '\\'
            ? 'C:\\private\\kernel-ops\\secret.php'
            : '/private/kernel-ops/secret.php';
        $rawMessage = 'raw-previous-throwable-message';
        $previous = new \RuntimeException($rawMessage);

        $result = self::execute(
            facade: self::facade(
                new KernelOpsHandledReasonTracer(),
                new KernelOpsHandledReasonMeter(),
                new KernelOpsHandledReasonLogger(),
            ),
            operation: 'config.debug',
            callback: static function () use ($absolutePath, $previous): OpsResult {
                throw ConfigDirectiveTypeMismatchException::mergeDirectiveValueMustBeMap(
                    $absolutePath,
                    $previous,
                );
            },
        );

        self::assertSame('handled_error', $result->outcome());
        self::assertSame(
            ConfigDirectiveTypeMismatchException::REASON_MERGE_DIRECTIVE_VALUE_MUST_BE_MAP,
            $result->reason(),
        );

        $surface = \var_export(
            [
                'appTarget' => $result->appTarget(),
                'preset' => $result->preset(),
                'reason' => $result->reason(),
                'data' => $result->data(),
            ],
            true,
        );

        self::assertStringNotContainsString($absolutePath, $surface);
        self::assertStringNotContainsString($rawMessage, $surface);
        self::assertStringNotContainsString(\RuntimeException::class, $surface);
    }

    public function testValidationAndSuccessReasonSemanticsRemainStableWithoutDuplicateDebugValidation(): void
    {
        $success = self::invokeFacadeResult(
            method: 'successResult',
            operation: 'config.debug',
            reason: null,
        );

        self::assertSame('success', $success->outcome());
        self::assertNull($success->reason());

        $handled = self::invokeFacadeResult(
            method: 'handledResult',
            operation: 'config.debug',
            reason: ConfigInvalidException::REASON_VALIDATION_FAILED,
        );

        self::assertSame('handled_error', $handled->outcome());
        self::assertSame('config-validation-failed', $handled->reason());

        $source = self::methodSource('debugConfig', 'compileConfig');

        self::assertSame(1, \substr_count($source, '$this->configKernel->compile('));
        self::assertStringNotContainsString('ConfigValidator', $source);
        self::assertStringNotContainsString('getMessage()', $source);
        self::assertStringNotContainsString('getPrevious()', $source);
        self::assertMatchesRegularExpression(
            '/\$validation = self::validationResult\(\$compiled\);\s*' .
            'if \(\$validation->isFailure\(\)\) \{\s*' .
            'return \$this->handledResult\(.*?' .
            'reason: ConfigInvalidException::REASON_VALIDATION_FAILED/s',
            $source,
        );
    }

    public function testContainerDefinitionAndCompileReasonsRemainActionableThroughHandledBoundary(): void
    {
        $cases = [
            ContainerDefinitionInvalidException::withReason(
                ContainerDefinitionInvalidException::REASON_PROVIDER_INVALID,
            ),
            ContainerDefinitionInvalidException::withReason(
                ContainerDefinitionInvalidException::REASON_DEFINITION_INVALID,
            ),
            ContainerDefinitionInvalidException::withReason(
                ContainerDefinitionInvalidException::REASON_REFERENCE_INVALID,
            ),
            ContainerDefinitionInvalidException::withReason(
                ContainerDefinitionInvalidException::REASON_REQUIRED_SERVICE_INVALID,
            ),
            ContainerCompileFailedException::withReason(ContainerCompileFailedException::REASON_COMPILE_FAILED),
            ContainerCompileFailedException::withReason(ContainerCompileFailedException::REASON_DEFINITION_INVALID),
            ContainerCompileFailedException::withReason(ContainerCompileFailedException::REASON_FACTORY_INVALID),
            ContainerCompileFailedException::withReason(ContainerCompileFailedException::REASON_ARGUMENT_INVALID),
            ContainerCompileFailedException::withReason(ContainerCompileFailedException::REASON_PARAMETER_INVALID),
            ContainerCompileFailedException::withReason(ContainerCompileFailedException::REASON_TAG_INVALID),
            ContainerCompileFailedException::withReason(ContainerCompileFailedException::REASON_GRAPH_INVALID),
            ContainerCompileFailedException::withReason(ContainerCompileFailedException::REASON_CLOSURE_DEFINITION),
            ContainerCompileFailedException::withReason(ContainerCompileFailedException::REASON_CALLABLE_DEFINITION),
            ContainerCompileFailedException::withReason(
                ContainerCompileFailedException::REASON_NON_DETERMINISTIC_VALUE,
            ),
        ];

        foreach ($cases as $exception) {
            $result = self::execute(
                facade: self::facade(
                    new KernelOpsHandledReasonTracer(),
                    new KernelOpsHandledReasonMeter(),
                    new KernelOpsHandledReasonLogger(),
                ),
                operation: 'config.hash',
                callback: static function () use ($exception): OpsResult {
                    throw $exception;
                },
            );

            self::assertSame('handled_error', $result->outcome());
            self::assertSame($exception->reason(), $result->reason());
            self::assertSame([], $result->data());
        }
    }

    public function testUnresolvedRequiredServicesRemainFailClosed(): void
    {
        $definitions = new ContainerDefinitionBuilder();
        $definitions->requireService(ResponseFactoryInterface::class);
        $definitionSet = $definitions->build();
        $graph = self::containerCompiler()->compile($definitionSet);

        try {
            new ContainerGraphCompletenessValidator()->validate($graph, $definitionSet);
            self::fail('An unresolved required service must fail graph completeness validation.');
        } catch (ContainerDefinitionInvalidException $exception) {
            self::assertSame(
                ContainerDefinitionInvalidException::REASON_REQUIRED_SERVICE_INVALID,
                $exception->reason(),
            );
        }
    }

    public function testUnexpectedFailuresAloneBecomeGenericOperationFailed(): void
    {
        foreach (
            [
                new \LogicException('unclassified-operation-failure'),
                new KernelOpsFailedException(KernelOpsFailedException::REASON_REFERENCE_INVALID),
            ] as $failure
        ) {
            try {
                self::execute(
                    facade: self::facade(
                        new KernelOpsHandledReasonTracer(),
                        new KernelOpsHandledReasonMeter(),
                        new KernelOpsHandledReasonLogger(),
                    ),
                    operation: 'config.hash',
                    callback: static function () use ($failure): OpsResult {
                        throw $failure;
                    },
                );

                self::fail('An unclassified failure must not become a handled Kernel Ops result.');
            } catch (KernelOpsFailedException $exception) {
                self::assertSame(
                    KernelOpsFailedException::REASON_OPERATION_FAILED,
                    $exception->reason(),
                );
                self::assertNull($exception->getPrevious());
            }
        }
    }

    public function testTargetLocalSourceHostAndRoutingFailuresPreserveAdmittedReasons(): void
    {
        $cases = [
            [
                'Coretsia\\Kernel\\Tests\\Integration\\MissingTargetLocalProvider',
                KernelOpsFailedException::REASON_PROVIDER_INVALID,
            ],
            [
                KernelOpsTargetLocalDefinitionInvalidProvider::class,
                KernelOpsFailedException::REASON_DEFINITION_INVALID,
            ],
            [
                KernelOpsTargetLocalReferenceInvalidProvider::class,
                KernelOpsFailedException::REASON_REFERENCE_INVALID,
            ],
            [
                KernelOpsTargetLocalRequiredServiceInvalidProvider::class,
                KernelOpsFailedException::REASON_REQUIRED_SERVICE_INVALID,
            ],
        ];

        foreach ($cases as [$providerClass, $expectedReason]) {
            $root = ArtifactPipelineTestSupport::temporaryRoot('kernel-ops-target-local-source-host');

            ArtifactPipelineTestSupport::writePhpReturn(
                $root . '/apps/providers.php',
                [
                    'api' => [$providerClass],
                ],
            );

            try {
                try {
                    new KernelOpsHostBooter()->bootForTarget(
                        new KernelOpsHostInput($root),
                        AppTarget::Api,
                    );

                    self::fail('The target-local source host must preserve the admitted provider reason.');
                } catch (KernelOpsFailedException $exception) {
                    self::assertSame($expectedReason, $exception->reason());
                    self::assertNull($exception->getPrevious());
                }

                $targets = new RoutesCommandTargetResolver(
                    paths: new RuntimePathContext($root, $root . '/var/cache'),
                    diagnostics: new RuntimeDiagnosticsInput('test', false),
                    modulePlan: self::consoleRoutingPlan(),
                    hostBooter: new KernelOpsHostBooter(),
                );

                foreach (
                    [
                        [new RoutesValidateCommand($targets), RoutesValidateCommand::NAME],
                        [new RoutesCompileCommand($targets), RoutesCompileCommand::NAME],
                    ] as [$command, $name]
                ) {
                    $output = new CommandOutputBuffer();
                    $exitCode = $command->run(
                        new ArgvInput(
                            tokens: [$name, '--app=api'],
                            commandName: $name,
                            arguments: [],
                            options: ['app' => 'api'],
                        ),
                        $output,
                    );

                    self::assertSame(1, $exitCode);
                    self::assertSame(
                        [
                            [
                                'code' => KernelOpsFailedException::ERROR_CODE,
                                'message' => $expectedReason,
                                'type' => 'error',
                            ],
                        ],
                        $output->finalize()->records(),
                    );
                }
            } finally {
                ArtifactPipelineTestSupport::removeTree($root);
            }
        }
    }

    public function testUltraEarlyCliBootstrapFailureContractRemainsIndependent(): void
    {
        $cliRoot = \dirname(__DIR__, 5) . '/packages/platform/cli/src';
        $hostSource = \file_get_contents($cliRoot . '/Bootstrap/CliHostBootstrap.php');
        $runnerSource = \file_get_contents($cliRoot . '/Bootstrap/UltraEarlyDoctorRunner.php');
        $entrypointSource = \file_get_contents($cliRoot . '/Bootstrap/Entrypoint/cli.php');

        self::assertIsString($hostSource);
        self::assertIsString($runnerSource);
        self::assertIsString($entrypointSource);

        self::assertStringContainsString('catch (\\Throwable)', $hostSource);
        self::assertStringContainsString(
            'CORETSIA_CLI_HOST_BOOT_FAILED: host-boot-failed',
            $hostSource,
        );
        self::assertStringContainsString('return 1;', $hostSource);
        self::assertStringNotContainsString('$exception->getMessage()', $hostSource);
        self::assertStringNotContainsString('KernelOpsFailedException', $hostSource);
        self::assertStringNotContainsString('KernelOpsHostBooter', $runnerSource);
        self::assertStringNotContainsString('KernelOpsFacade', $runnerSource);

        $doctorSelection = \strpos($entrypointSource, '$doctor =');
        $ultraEarly = \strpos($entrypointSource, 'new UltraEarlyDoctorRunner()->run($argv, $writer)');
        $hostPathResolution = \strpos($entrypointSource, 'new CliEntrypointPathsResolver()->resolve(');

        self::assertIsInt($doctorSelection);
        self::assertIsInt($ultraEarly);
        self::assertIsInt($hostPathResolution);
        self::assertTrue($doctorSelection < $ultraEarly);
        self::assertTrue($ultraEarly < $hostPathResolution);
    }

    public function testExternalHttpFactoryGraphFailuresRemainHandledAndValidBindingsCompile(): void
    {
        $missingBindingsRoot = self::httpFactoryApplicationRoot(false);

        try {
            $ops = self::operations($missingBindingsRoot);
            $request = new KernelOpsRequest('web');
            $validation = $ops->validateConfig($request);

            self::assertSame('success', $validation->outcome());
            self::assertSame(['counts', 'valid'], \array_keys($validation->data()));
            self::assertTrue($validation->data()['valid']);

            foreach (
                [
                    ['hashConfig', 'config.hash'],
                    ['compileConfig', 'config.compile'],
                    ['verifyCache', 'cache.verify'],
                ] as [$method, $operation]
            ) {
                $result = $ops->{$method}($request);

                self::assertSame($operation, $result->operation());
                self::assertSame('handled_error', $result->outcome());
                self::assertSame(
                    ContainerCompileFailedException::REASON_GRAPH_INVALID,
                    $result->reason(),
                );
                self::assertSame([], $result->data());
            }

            self::assertDirectoryDoesNotExist($missingBindingsRoot . '/var/cache/web');

            self::assertKernelCommandFailure(
                new ConfigHashCommand($ops, new KernelOpsRequestResolver()),
                'web',
            );
            self::assertKernelCommandFailure(
                new ConfigCompileCommand($ops, new KernelOpsRequestResolver()),
                'web',
            );
            self::assertKernelCommandFailure(
                new CacheVerifyCommand($ops, new KernelOpsRequestResolver()),
                'web',
            );
        } finally {
            ArtifactPipelineTestSupport::removeTree($missingBindingsRoot);
        }

        $boundRoot = self::httpFactoryApplicationRoot(true);

        try {
            $ops = self::operations($boundRoot);
            $request = new KernelOpsRequest('web');
            $validation = $ops->validateConfig($request);

            self::assertSame('success', $validation->outcome());
            self::assertSame(['counts', 'valid'], \array_keys($validation->data()));
            self::assertTrue($validation->data()['valid']);

            $hash = $ops->hashConfig($request);
            self::assertSame('success', $hash->outcome());

            $compile = $ops->compileConfig($request);
            self::assertSame('success', $compile->outcome());
            self::assertSame($hash->data()['generation_id'], $compile->data()['generation_id']);

            $verify = $ops->verifyCache($request);
            self::assertSame('success', $verify->outcome());
            self::assertSame('clean', $verify->data()['state']);
        } finally {
            ArtifactPipelineTestSupport::removeTree($boundRoot);
        }
    }

    private static function assertKernelCommandFailure(
        CommandInterface $command,
        string $target,
    ): void {
        $name = $command->name();
        $output = new CommandOutputBuffer();
        $exitCode = $command->run(
            new ArgvInput(
                tokens: [$name, '--target=' . $target],
                commandName: $name,
                arguments: [],
                options: ['target' => $target],
            ),
            $output,
        );

        self::assertSame(1, $exitCode);
        $records = $output->finalize()->records();
        self::assertCount(1, $records);
        self::assertSame('json', $records[0]['type']);
        self::assertSame('handled_error', $records[0]['payload']['outcome']);
        self::assertSame(
            ContainerCompileFailedException::REASON_GRAPH_INVALID,
            $records[0]['payload']['reason'],
        );
        self::assertSame([], $records[0]['payload']['data']);
    }

    private static function httpFactoryApplicationRoot(bool $withBindings): string
    {
        $root = ArtifactPipelineTestSupport::temporaryRoot(
            $withBindings ? 'kernel-ops-http-factory-bound' : 'kernel-ops-http-factory-unbound',
        );

        ArtifactPipelineTestSupport::writePhpReturn(
            $root . '/config/logging.php',
            ['driver' => 'null'],
        );
        ArtifactPipelineTestSupport::writePhpReturn(
            $root . '/config/app.php',
            [
                'moduleOverrides' => [
                    'console' => [
                        'exclude' => [
                            'platform.http',
                            'platform.http-app',
                            'platform.problem-details',
                        ],
                    ],
                ],
            ],
        );
        ArtifactPipelineTestSupport::writePhpReturn(
            $root . '/apps/web/config/http.php',
            ['factory' => 'external'],
        );

        if ($withBindings) {
            ArtifactPipelineTestSupport::writePhpReturn(
                $root . '/apps/providers.php',
                [
                    'web' => [
                        KernelOpsExternalHttpFactoriesProvider::class,
                    ],
                ],
            );
        }

        return $root;
    }

    private static function operations(string $applicationRoot): KernelOpsInterface
    {
        $container = new KernelOpsHostBooter()->boot(
            new KernelOpsHostInput($applicationRoot),
        );
        $ops = $container->get(KernelOpsInterface::class);

        self::assertInstanceOf(KernelOpsInterface::class, $ops);

        return $ops;
    }

    private static function containerCompiler(): ContainerCompiler
    {
        return new ContainerCompiler(
            new KernelOpsHandledReasonTracer(),
            new KernelOpsHandledReasonMeter(),
            new KernelOpsHandledReasonLogger(),
            new Stopwatch(),
        );
    }

    private static function consoleRoutingPlan(): ModulePlan
    {
        $foundation = ModuleId::fromString('core.foundation');
        $kernel = ModuleId::fromString('core.kernel');
        $redaction = ModuleId::fromString('platform.redaction');
        $routing = ModuleId::fromString('platform.routing');

        return new ModulePlan(
            app: 'console',
            enabled: [$foundation, $kernel, $redaction, $routing],
            excluded: [],
            topologicalOrder: [$foundation, $kernel, $redaction, $routing],
            modules: [
                new ModulePlanEntry($foundation, 'coretsia/core-foundation'),
                new ModulePlanEntry($kernel, 'coretsia/core-kernel', [$foundation]),
                new ModulePlanEntry($redaction, 'coretsia/platform-redaction', [$foundation]),
                new ModulePlanEntry($routing, 'coretsia/platform-routing', [$foundation, $kernel, $redaction]),
            ],
        );
    }

    private static function execute(
        KernelOpsFacade $facade,
        string $operation,
        callable $callback,
    ): OpsResult {
        $method = new ReflectionMethod(KernelOpsFacade::class, 'execute');
        $result = $method->invoke(
            $facade,
            $operation,
            new KernelOpsRequest('console'),
            $callback,
        );

        self::assertInstanceOf(OpsResult::class, $result);

        return $result;
    }

    private static function invokeFacadeResult(
        string $method,
        string $operation,
        ?string $reason,
    ): OpsResult {
        $facade = new ReflectionClass(KernelOpsFacade::class)->newInstanceWithoutConstructor();
        $reflection = new ReflectionMethod(KernelOpsFacade::class, $method);

        $result = $method === 'successResult'
            ? $reflection->invoke($facade, $operation, 'console', 'test', [])
            : $reflection->invoke($facade, $operation, 'console', 'test', $reason, []);

        self::assertInstanceOf(OpsResult::class, $result);

        return $result;
    }

    private static function facade(
        TracerPortInterface $tracer,
        MeterPortInterface $meter,
        AbstractLogger $logger,
    ): KernelOpsFacade {
        return new KernelOpsFacade(
            hostInput: new KernelOpsHostInput('/fixture/application'),
            bootstrapConfigResolver: self::uninitialized(BootstrapConfigResolver::class),
            moduleResolutionOrchestrator: self::uninitialized(ModuleResolutionOrchestrator::class),
            configKernel: self::uninitialized(ConfigKernel::class),
            runtimeContainerGraphCompiler: self::uninitialized(RuntimeContainerGraphCompiler::class),
            configFingerprintInputBuilder: self::uninitialized(ConfigFingerprintInputBuilder::class),
            fingerprintCalculator: self::uninitialized(FingerprintCalculator::class),
            configSourceLocationBuilder: self::uninitialized(ConfigSourceLocationBuilder::class),
            kernelArtifactOperation: self::uninitialized(KernelArtifactOperation::class),
            kernelConfig: [],
            contextAccessor: new class() implements ContextAccessorInterface {
                public function has(string $key): bool
                {
                    return false;
                }

                public function get(string $key): mixed
                {
                    return null;
                }
            },
            correlationIdProvider: new class() implements CorrelationIdProviderInterface {
                public function correlationId(): ?string
                {
                    return null;
                }
            },
            tracer: $tracer,
            meter: $meter,
            logger: $logger,
            stopwatch: new Stopwatch(),
            bootstrapSourceResolver: ModeInfrastructureTestSupport::bootstrapSourceResolver(),
        );
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function uninitialized(string $class): object
    {
        /** @var T $instance */
        $instance = new ReflectionClass($class)->newInstanceWithoutConstructor();

        return $instance;
    }

    private static function moduleResolutionSource(): string
    {
        $source = \file_get_contents(__DIR__ . '/../../src/Module/ModuleResolutionOrchestrator.php');

        self::assertIsString($source);

        return $source;
    }

    private static function methodSource(string $start, string $end): string
    {
        $source = \file_get_contents(__DIR__ . '/../../src/Ops/KernelOpsFacade.php');
        self::assertIsString($source);
        $from = \strpos($source, 'public function ' . $start);
        $to = \strpos($source, 'public function ' . $end);
        self::assertIsInt($from);
        self::assertIsInt($to);

        return \substr($source, $from, $to - $from);
    }
}

final class KernelOpsTargetLocalDefinitionInvalidProvider implements ContainerDefinitionProviderInterface
{
    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        throw ContainerDefinitionInvalidException::withReason(
            ContainerDefinitionInvalidException::REASON_DEFINITION_INVALID,
        );
    }
}

final class KernelOpsTargetLocalReferenceInvalidProvider implements ContainerDefinitionProviderInterface
{
    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        throw ContainerDefinitionInvalidException::withReason(
            ContainerDefinitionInvalidException::REASON_REFERENCE_INVALID,
        );
    }
}

final class KernelOpsTargetLocalRequiredServiceInvalidProvider implements ContainerDefinitionProviderInterface
{
    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        throw ContainerDefinitionInvalidException::withReason(
            ContainerDefinitionInvalidException::REASON_REQUIRED_SERVICE_INVALID,
        );
    }
}

final class KernelOpsExternalHttpFactoriesProvider implements ContainerDefinitionProviderInterface
{
    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        $definitions
            ->classService(ResponseFactoryInterface::class, KernelOpsExternalHttpResponseFactory::class)
            ->classService(StreamFactoryInterface::class, KernelOpsExternalHttpStreamFactory::class);
    }
}

final class KernelOpsExternalHttpResponseFactory implements ResponseFactoryInterface
{
    public function createResponse(int $code = 200, string $reasonPhrase = ''): ResponseInterface
    {
        throw new \LogicException('http-test-response-factory-not-invoked');
    }
}

final class KernelOpsExternalHttpStreamFactory implements StreamFactoryInterface
{
    public function createStream(string $content = ''): StreamInterface
    {
        throw new \LogicException('http-test-stream-factory-not-invoked');
    }

    public function createStreamFromFile(string $filename, string $mode = 'r'): StreamInterface
    {
        throw new \LogicException('http-test-stream-factory-not-invoked');
    }

    public function createStreamFromResource($resource): StreamInterface
    {
        throw new \LogicException('http-test-stream-factory-not-invoked');
    }
}

final class KernelOpsHandledReasonTracer implements TracerPortInterface
{
    /** @var list<KernelOpsHandledReasonSpan> */
    public array $spans = [];

    public function startSpan(string $name, array $attributes = []): SpanInterface
    {
        $span = new KernelOpsHandledReasonSpan($name, $attributes);
        $this->spans[] = $span;

        return $span;
    }

    public function inSpan(string $name, callable $callback, array $attributes = []): mixed
    {
        return $callback($this->startSpan($name, $attributes));
    }

    public function currentSpan(): ?SpanInterface
    {
        return null;
    }
}

final class KernelOpsHandledReasonSpan implements SpanInterface
{
    public function __construct(
        private readonly string $spanName,
        public array $attributes,
    ) {
    }

    public function name(): string
    {
        return $this->spanName;
    }

    public function setAttribute(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
    }

    public function setAttributes(array $attributes): void
    {
        $this->attributes = [...$this->attributes, ...$attributes];
    }

    public function addEvent(string $name, array $attributes = []): void
    {
    }

    public function recordException(\Throwable $throwable, array $attributes = []): void
    {
    }

    public function end(): void
    {
    }
}

final class KernelOpsHandledReasonMeter implements MeterPortInterface
{
    public array $increments = [];
    public array $observations = [];

    public function increment(string $name, int $delta = 1, array $labels = []): void
    {
        $this->increments[] = ['name' => $name, 'labels' => $labels];
    }

    public function observe(string $name, int $value, array $labels = []): void
    {
        $this->observations[] = ['name' => $name, 'labels' => $labels];
    }
}

final class KernelOpsHandledReasonLogger extends AbstractLogger
{
    public array $records = [];

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->records[] = ['message' => (string) $message, 'context' => $context];
    }
}
