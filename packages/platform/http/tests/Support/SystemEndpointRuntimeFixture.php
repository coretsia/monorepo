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

namespace Coretsia\Platform\Http\Tests\Support;

use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Context\ContextAccessorInterface;
use Coretsia\Contracts\Context\ContextKeys;
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Contracts\Observability\Errors\ErrorDescriptor;
use Coretsia\Contracts\Observability\Errors\ErrorHandlingContext;
use Coretsia\Contracts\Observability\Errors\ErrorReporterPortInterface;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\SpanInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Contracts\Routing\RouteMatch;
use Coretsia\Contracts\Routing\RouterInterface;
use Coretsia\Contracts\Runtime\KernelRuntimeInterface;
use Coretsia\Contracts\Runtime\UnitOfWorkHandle;
use Coretsia\Foundation\Clock\FrozenClock;
use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Context\ContextStore;
use Coretsia\Foundation\Logging\NoopLogger;
use Coretsia\Foundation\Observability\Metrics\NoopMeter;
use Coretsia\Foundation\Observability\Tracing\NoopTracer;
use Coretsia\Foundation\Provider\FoundationServiceProvider;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Artifacts\ArtifactEnvelopeFactory;
use Coretsia\Kernel\Artifacts\Verifier\ArtifactSchemaValidator;
use Coretsia\Kernel\Config\ArrayConfigRepository;
use Coretsia\Kernel\Config\ConfigMerger;
use Coretsia\Kernel\Config\DirectiveProcessor;
use Coretsia\Kernel\Config\Validation\ConfigNamespaceGuard;
use Coretsia\Kernel\Container\CompiledContainerFactory;
use Coretsia\Kernel\Container\ContainerCompiler;
use Coretsia\Kernel\Container\ContainerGraphCompletenessValidator;
use Coretsia\Kernel\Container\RuntimeContainerSeedSet;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModulePlanEntry;
use Coretsia\Kernel\Provider\KernelServiceProvider;
use Coretsia\Kernel\Runtime\RuntimeDiagnosticsInput;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Platform\Errors\Provider\ErrorsServiceProvider;
use Coretsia\Platform\Http\HttpKernel;
use Coretsia\Platform\Http\Maintenance\MaintenanceStateStore;
use Coretsia\Platform\Http\Provider\HttpServiceProvider;
use Coretsia\Platform\Http\Routing\FallbackRouter;
use Coretsia\Platform\HttpApp\Provider\HttpAppServiceProvider;
use Coretsia\Platform\Metrics\Provider\MetricsServiceProvider;
use Coretsia\Platform\ProblemDetails\Provider\ProblemDetailsServiceProvider;
use Coretsia\Platform\Redaction\Provider\RedactionServiceProvider;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;

/**
 * Canonical source/compiled HTTP graph with application-local test fixtures.
 *
 * All executable doubles are resolved from declarative class definitions.
 * PHPUnit stubs and failure objects are supplied only after graph construction.
 */
final readonly class SystemEndpointRuntimeFixture
{
    public const int TIMESTAMP = 1700000000;

    public const string CORRELATION_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';

    public SystemEndpointRequestProbe $requestProbe;

    private function __construct(
        public Container $container,
        private string $root,
        private \Closure $stub,
    ) {
        $this->requestProbe = new SystemEndpointRequestProbe();
    }

    /** @return iterable<string, array{string}> */
    public static function modes(): iterable
    {
        yield 'source' => ['source'];
        yield 'compiled' => ['compiled'];
    }

    /**
     * @param \Closure(class-string): object $stub
     * @param array<string, mixed> $options
     */
    public static function boot(string $mode, \Closure $stub, array $options = []): self
    {
        $root = \sys_get_temp_dir() . '/coretsia-http-endpoint-' . \bin2hex(\random_bytes(12));
        if (!\mkdir($root, 0700)) {
            throw new \RuntimeException('http-endpoint-fixture-root-failed');
        }

        try {
            $packages = \dirname(__DIR__, 4);
            $http = require __DIR__ . '/../../config/http.php';
            $http['factory'] = 'external';
            $http['maintenance']['enabled'] = false;
            $http['tracing']['enabled'] = false;
            $http['context']['enrich']['enabled'] = false;
            $http['request']['json']['enabled'] = false;
            $http['security_headers']['enabled'] = true;
            $kernel = require $packages . '/core/kernel/config/kernel.php';
            $overrides = $options['http'] ?? [];
            if ($overrides !== []) {
                $directives = new DirectiveProcessor(
                    new ConfigNamespaceGuard($kernel['config']['forbidden_top_level_roots']),
                );
                $http = new ConfigMerger($directives)->merge(
                    $http,
                    $directives->processRootSubtree('http', $overrides),
                );
            }
            if ($options['earlier'] ?? false) {
                $http['middleware']['app_pre'][] = SystemEndpointEarlierMiddleware::class;
            }

            $config = [
                'foundation' => require $packages . '/core/foundation/config/foundation.php',
                'kernel' => $kernel,
                'http' => $http,
            ];
            $httpApp = $options['httpApp'] ?? false;
            $problemDetails = $httpApp || ($options['problemDetails'] ?? false);
            $metricsModule = $options['metricsModule'] ?? false;
            $reporter = $options['reporter'] ?? false;
            $providers = [
                ['core.foundation', new FoundationServiceProvider(), []],
                ['core.kernel', new KernelServiceProvider(), ['core.foundation']],
                ['platform.redaction', new RedactionServiceProvider(), ['core.foundation']],
                [
                    'platform.http',
                    new HttpServiceProvider(),
                    ['core.foundation', 'core.kernel', 'platform.redaction'],
                ],
            ];
            if ($metricsModule) {
                $config['metrics'] = require $packages . '/platform/metrics/config/metrics.php';
                $providers[] = ['platform.metrics', new MetricsServiceProvider(), ['core.foundation']];
            }
            if ($problemDetails || $reporter) {
                $config['errors'] = require $packages . '/platform/errors/config/errors.php';
                $config['errors']['reporting']['enabled'] = $reporter;
                $providers[] = [
                    'platform.errors',
                    new ErrorsServiceProvider(),
                    ['core.foundation', 'platform.redaction'],
                ];
            }
            if ($problemDetails) {
                $config['problem_details'] = require $packages . '/platform/problem-details/config/problem_details.php';

                $problemDetailsOverrides = $options['problem_details'] ?? [];
                if ($problemDetailsOverrides !== []) {
                    $directives = new DirectiveProcessor(
                        new ConfigNamespaceGuard($kernel['config']['forbidden_top_level_roots']),
                    );
                    $config['problem_details'] = new ConfigMerger($directives)->merge(
                        $config['problem_details'],
                        $directives->processRootSubtree('problem_details', $problemDetailsOverrides),
                    );
                }

                $providers[] = [
                    'platform.problem-details',
                    new ProblemDetailsServiceProvider(),
                    ['core.foundation', 'platform.errors'],
                ];
            }

            if ($httpApp) {
                $config['http_app'] = require $packages . '/platform/http-app/config/http_app.php';
                // The routing port is supplied by the recording fixture.
                $providers[] = [
                    'platform.routing',
                    null,
                    ['core.foundation', 'core.kernel', 'platform.redaction'],
                ];
                $providers[] = [
                    'platform.http-app',
                    new HttpAppServiceProvider(),
                    [
                        'core.foundation',
                        'platform.errors',
                        'platform.http',
                        'platform.problem-details',
                        'platform.routing',
                    ],
                ];
            }

            $definitions = new ContainerDefinitionBuilder();
            $context = new ContainerDefinitionContext($config);
            $ids = [];
            $entries = [];
            foreach ($providers as [$id, $provider, $requires]) {
                $provider?->define($definitions, $context);
                $moduleId = ModuleId::fromString($id);
                $ids[] = $moduleId;
                $entries[] = new ModulePlanEntry(
                    $moduleId,
                    'coretsia/' . \str_replace('.', '-', $id),
                    \array_map(ModuleId::fromString(...), $requires),
                );
            }
            $plan = new ModulePlan('web', $ids, [], $ids, $entries);

            $definitions
                ->classService(SystemEndpointPsrFactories::class, SystemEndpointPsrFactories::class)
                ->alias(ResponseFactoryInterface::class, SystemEndpointPsrFactories::class)
                ->alias(StreamFactoryInterface::class, SystemEndpointPsrFactories::class)
                ->classService(
                    SystemEndpointKernelRuntime::class,
                    SystemEndpointKernelRuntime::class,
                    [ContainerValueReference::service(ContextStore::class)],
                )
                ->alias(KernelRuntimeInterface::class, SystemEndpointKernelRuntime::class)
                ->classService(
                    LoggerInterface::class,
                    SystemEndpointRecordingLogger::class,
                    [$options['throwLogger'] ?? false],
                );

            if ($httpApp) {
                $definitions
                    ->classService(RouterInterface::class, SystemEndpointRecordingRouter::class)
                    ->classService(
                        SystemEndpointRecordingAction::SERVICE_ID,
                        SystemEndpointRecordingAction::class,
                        [ContainerValueReference::service(ContextAccessorInterface::class)],
                    )
                    ->tag(
                        ReservedTags::HTTP_APP_ACTION,
                        SystemEndpointRecordingAction::SERVICE_ID,
                        priority: 0,
                        meta: [],
                    );
            }
            if ($options['recordTracer'] ?? false) {
                $definitions->classService(
                    TracerPortInterface::class,
                    SystemEndpointRecordingTracer::class,
                    [
                        $options['throwSpanStart'] ?? false,
                        $options['throwSpanAttribute'] ?? false,
                        $options['throwSpanEnd'] ?? false,
                    ],
                );
            }

            if ($options['recordMeter'] ?? !$metricsModule) {
                $definitions->classService(
                    MeterPortInterface::class,
                    SystemEndpointRecordingMeter::class,
                    [$options['throwMeter'] ?? false],
                );
            }
            if ($reporter) {
                $definitions->classService(ErrorReporterPortInterface::class, SystemEndpointRecordingReporter::class);
            }
            if ($options['earlier'] ?? false) {
                $definitions->classService(
                    SystemEndpointEarlierMiddleware::class,
                    SystemEndpointEarlierMiddleware::class,
                    [
                        ContainerValueReference::service(ResponseFactoryInterface::class),
                        ContainerValueReference::service(StreamFactoryInterface::class),
                    ],
                );
            }

            $clock = match ($options['clock'] ?? 'frozen') {
                'frozen' => FrozenClock::class,
                'recording' => SystemEndpointRecordingClock::class,
                'sequential' => SystemEndpointSequentialClock::class,
                'throwing' => SystemEndpointThrowingClock::class,
                default => throw new \InvalidArgumentException('http-endpoint-fixture-clock-invalid'),
            };
            $timestamp = $options['timestamp'] ?? self::TIMESTAMP;
            if ($clock === FrozenClock::class) {
                $definitions->classMethodFactory($clock, SystemEndpointClockFactory::class, 'frozen', [$timestamp]);
            } else {
                $arguments = match ($clock) {
                    SystemEndpointRecordingClock::class => [$timestamp],
                    SystemEndpointSequentialClock::class => [
                        $options['timestamps'] ?? [
                            self::TIMESTAMP,
                            self::TIMESTAMP + 1,
                        ],
                    ],
                    default => [],
                };
                $definitions->classService($clock, $clock, $arguments);
            }
            $definitions->alias(ClockInterface::class, $clock);

            $set = $definitions->build();
            $paths = new RuntimePathContext($root, $root . '/var/cache');
            $repository = new ArrayConfigRepository($config, $options['sources'] ?? []);

            // Compiled graph reconstruction alone does not load an artifact generation.
            // A loaded-generation state is an explicitly supplied synthetic fixture input.
            $diagnostics = new RuntimeDiagnosticsInput(
                $options['appEnv'] ?? 'test',
                $options['artifactGenerationLoaded'] ?? false,
            );

            if ($mode === 'source' && $diagnostics->artifactGenerationLoaded()) {
                throw new \InvalidArgumentException('http-endpoint-fixture-generation-state-invalid');
            }
            if ($mode === 'source') {
                $builder = new ContainerBuilder($config);
                $builder->instance(ConfigRepositoryInterface::class, $repository);
                $builder->instance(TagRegistry::class, $builder->tagRegistry());
                $builder->instance(ModulePlan::class, $plan);
                $builder->instance(RuntimeDiagnosticsInput::class, $diagnostics);
                $builder->instance(RuntimePathContext::class, $paths);
                $container = $builder->applyDefinitions($set)->build();
            } elseif ($mode === 'compiled') {
                $compiler = new ContainerCompiler(new NoopTracer(), new NoopMeter(), new NoopLogger(), new Stopwatch());
                $graph = $compiler->compile($set);
                new ContainerGraphCompletenessValidator()->validate($graph, $set);
                $envelope = new ArtifactEnvelopeFactory()->container(
                    \str_repeat('a', 64),
                    ['kind' => 'compiled', 'compiled' => true, ...$graph->toArray()],
                );
                $container = new CompiledContainerFactory(new ArtifactSchemaValidator())->buildFromEnvelope(
                    $envelope,
                    new RuntimeContainerSeedSet([
                        ConfigRepositoryInterface::class => $repository,
                        ModulePlan::class => $plan,
                        RuntimeDiagnosticsInput::class => $diagnostics,
                        RuntimePathContext::class => $paths,
                    ]),
                );
            } else {
                throw new \InvalidArgumentException('http-endpoint-fixture-mode-invalid');
            }

            $fixture = new self($container, $root, $stub);
            $fixture->factories()->stub = $stub;

            return $fixture;
        } catch (\Throwable $throwable) {
            self::removeTree($root);
            throw $throwable;
        }
    }

    public function kernel(): HttpKernel
    {
        return $this->container->get(HttpKernel::class);
    }

    public function router(): FallbackRouter
    {
        return $this->container->get(FallbackRouter::class);
    }

    public function clock(): ClockInterface
    {
        return $this->container->get(ClockInterface::class);
    }

    public function factories(): SystemEndpointPsrFactories
    {
        return $this->container->get(SystemEndpointPsrFactories::class);
    }

    public function runtime(): SystemEndpointKernelRuntime
    {
        return $this->container->get(KernelRuntimeInterface::class);
    }

    public function meter(): MeterPortInterface
    {
        return $this->container->get(MeterPortInterface::class);
    }

    public function recordingMeter(): SystemEndpointRecordingMeter
    {
        return $this->container->get(MeterPortInterface::class);
    }

    public function recordingRouter(): SystemEndpointRecordingRouter
    {
        return $this->container->get(RouterInterface::class);
    }

    public function recordingAction(): SystemEndpointRecordingAction
    {
        return $this->container->get(SystemEndpointRecordingAction::SERVICE_ID);
    }

    public function recordingTracer(): SystemEndpointRecordingTracer
    {
        return $this->container->get(TracerPortInterface::class);
    }

    public function logger(): SystemEndpointRecordingLogger
    {
        return $this->container->get(LoggerInterface::class);
    }

    public function reporter(): SystemEndpointRecordingReporter
    {
        return $this->container->get(ErrorReporterPortInterface::class);
    }

    public function maintenance(): MaintenanceStateStore
    {
        return $this->container->get(MaintenanceStateStore::class);
    }

    public function makeMaintenanceUnavailable(): void
    {
        if (
            !\mkdir($this->root . '/var', 0700)
            || \file_put_contents($this->root . '/var/maintenance', 'blocked') === false
        ) {
            throw new \RuntimeException('http-endpoint-fixture-maintenance-failed');
        }
    }

    /**
     * @param array<string, list<string>> $headers
     * @param array<string, mixed> $serverParams
     * @param array<string, mixed> $attributes
     * @param StreamInterface|null $body
     * @param mixed $parsedBody
     * @param UriInterface|null $requestUri
     * @param array<string, mixed> $queryParams
     * @param array<string, mixed> $cookieParams
     * @param array<string, mixed> $uploadedFiles
     */
    public function request(
        string $method,
        string $path,
        string $query = '',
        array $headers = [],
        ?\Throwable $uriFailure = null,
        ?\Throwable $pathFailure = null,
        array $serverParams = [],
        array $attributes = [],
        ?StreamInterface $body = null,
        mixed $parsedBody = null,
        ?UriInterface $requestUri = null,
        string $requestTarget = '',
        array $queryParams = [],
        array $cookieParams = [],
        array $uploadedFiles = [],
    ): ServerRequestInterface {
        $uriStub = $requestUri === null ? ($this->stub)(UriInterface::class) : null;

        /** @var UriInterface $uri */
        $uri = $requestUri ?? $uriStub;
        $body ??= $this->factories()->stream('');

        if ($uriStub !== null) {
            $uriStub->method('getPath')->willReturnCallback(static function () use ($path, $pathFailure): string {
                if ($pathFailure !== null) {
                    throw $pathFailure;
                }

                return $path;
            });
            $uriStub->method('getQuery')->willReturn($query);
            $uriStub->method('getScheme')->willReturn('http');
            $uriStub->method('getHost')->willReturn('example.test');
            $uriStub->method('getAuthority')->willReturn('example.test');
        }

        $request = ($this->stub)(ServerRequestInterface::class);
        $request->method('getMethod')->willReturn($method);
        $request->method('getRequestTarget')->willReturn($requestTarget);
        $request->method('getQueryParams')->willReturn($queryParams);
        $request->method('getCookieParams')->willReturn($cookieParams);
        $request->method('getUploadedFiles')->willReturn($uploadedFiles);
        $request->method('withMethod')->willReturnCallback(
            function (string $nextMethod) use (
                $method,
                $path,
                $query,
                $headers,
                $uriFailure,
                $pathFailure,
                $serverParams,
                $attributes,
                $body,
                $parsedBody,
                $uri,
                $requestTarget,
                $queryParams,
                $cookieParams,
                $uploadedFiles,
            ): ServerRequestInterface {
                $this->requestProbe->methodReplacements[] = [$method, $nextMethod];

                if ($this->requestProbe->withMethodFailure !== null) {
                    throw $this->requestProbe->withMethodFailure;
                }

                return $this->request(
                    $nextMethod,
                    $path,
                    $query,
                    $headers,
                    $uriFailure,
                    $pathFailure,
                    $serverParams,
                    $attributes,
                    $body,
                    $parsedBody,
                    $uri,
                    $requestTarget,
                    $queryParams,
                    $cookieParams,
                    $uploadedFiles,
                );
            },
        );
        $request->method('getServerParams')->willReturn($serverParams);
        $request->method('getAttributes')->willReturn($attributes);
        $request->method('getAttribute')->willReturnCallback(
            static fn (string $name, mixed $default = null): mixed => \array_key_exists($name, $attributes)
                ? $attributes[$name]
                : $default,
        );
        $request->method('withAttribute')->willReturnCallback(
            fn (string $name, mixed $value): ServerRequestInterface => $this->request(
                $method,
                $path,
                $query,
                $headers,
                $uriFailure,
                $pathFailure,
                $serverParams,
                \array_replace($attributes, [$name => $value]),
                $body,
                $parsedBody,
                $uri,
                $requestTarget,
                $queryParams,
                $cookieParams,
                $uploadedFiles,
            ),
        );
        $request->method('withoutAttribute')->willReturnCallback(
            fn (string $name): ServerRequestInterface => $this->request(
                $method,
                $path,
                $query,
                $headers,
                $uriFailure,
                $pathFailure,
                $serverParams,
                \array_diff_key($attributes, [$name => true]),
                $body,
                $parsedBody,
                $uri,
                $requestTarget,
                $queryParams,
                $cookieParams,
                $uploadedFiles,
            ),
        );
        $request->method('getUri')->willReturnCallback(static function () use ($uri, $uriFailure): UriInterface {
            if ($uriFailure !== null) {
                throw $uriFailure;
            }

            return $uri;
        });
        $request->method('getBody')->willReturn($body);
        $request->method('getParsedBody')->willReturn($parsedBody);
        $request->method('withBody')->willReturnCallback(
            fn (StreamInterface $nextBody): ServerRequestInterface => $this->request(
                $method,
                $path,
                $query,
                $headers,
                $uriFailure,
                $pathFailure,
                $serverParams,
                $attributes,
                $nextBody,
                $parsedBody,
                $uri,
                $requestTarget,
                $queryParams,
                $cookieParams,
                $uploadedFiles,
            ),
        );
        $request->method('withParsedBody')->willReturnCallback(
            fn (mixed $nextParsedBody): ServerRequestInterface => $this->request(
                $method,
                $path,
                $query,
                $headers,
                $uriFailure,
                $pathFailure,
                $serverParams,
                $attributes,
                $body,
                $nextParsedBody,
                $uri,
                $requestTarget,
                $queryParams,
                $cookieParams,
                $uploadedFiles,
            ),
        );
        SystemEndpointPsrFactories::configureHeaders($request, $headers);

        return $request;
    }

    public function close(): void
    {
        self::removeTree($this->root);
    }

    private static function removeTree(string $path): void
    {
        if (\is_dir($path) && !\is_link($path)) {
            foreach (new \FilesystemIterator($path, \FilesystemIterator::SKIP_DOTS) as $entry) {
                self::removeTree($entry->getPathname());
            }
            \rmdir($path);
        } elseif (\file_exists($path) || \is_link($path)) {
            \unlink($path);
        }
    }
}

/** Immutable PSR-7 response snapshots built by the selected test-owned PSR-17 factories. */
final class SystemEndpointPsrFactories implements ResponseFactoryInterface, StreamFactoryInterface
{
    public \Closure $stub;

    /** @var list<int> */
    public array $statuses = [];

    /** @var list<string> */
    public array $bodies = [];

    /** @var list<array<mixed>> */
    public array $mutations = [];

    /** @var list<string> */
    public array $headerRemovals = [];

    public ?\Throwable $responseFailure = null;

    public ?\Throwable $streamFailure = null;

    public function createResponse(int $code = 200, string $reasonPhrase = ''): ResponseInterface
    {
        $this->statuses[] = $code;
        if ($this->responseFailure !== null) {
            $failure = $this->responseFailure;
            $this->responseFailure = null;
            throw $failure;
        }

        return $this->response($code, [], $this->stream(''));
    }

    public function createStream(string $content = ''): StreamInterface
    {
        $this->bodies[] = $content;
        if ($this->streamFailure !== null) {
            $failure = $this->streamFailure;
            $this->streamFailure = null;
            throw $failure;
        }

        return $this->stream($content);
    }

    public function createStreamFromFile(string $filename, string $mode = 'r'): StreamInterface
    {
        throw new \LogicException('http-endpoint-fixture-file-unsupported');
    }

    public function createStreamFromResource($resource): StreamInterface
    {
        throw new \LogicException('http-endpoint-fixture-resource-unsupported');
    }

    public function stream(string $content): StreamInterface
    {
        $stream = ($this->stub)(StreamInterface::class);
        $position = 0;
        $stream->method('__toString')->willReturn($content);
        $stream->method('getContents')->willReturnCallback(
            static function () use ($content, &$position): string {
                $remaining = \substr($content, $position);
                $position = \strlen($content);

                return $remaining;
            },
        );
        $stream->method('getSize')->willReturn(\strlen($content));
        $stream->method('isReadable')->willReturn(true);
        $stream->method('isSeekable')->willReturn(true);
        $stream->method('tell')->willReturnCallback(
            static function () use (&$position): int {
                return $position;
            },
        );
        $stream->method('eof')->willReturnCallback(
            static function () use ($content, &$position): bool {
                return $position >= \strlen($content);
            },
        );
        $stream->method('read')->willReturnCallback(
            static function (int $length) use ($content, &$position): string {
                $chunk = \substr($content, $position, $length);
                $position += \strlen($chunk);

                return $chunk;
            },
        );
        $stream->method('rewind')->willReturnCallback(
            static function () use (&$position): void {
                $position = 0;
            },
        );
        $stream->method('seek')->willReturnCallback(
            static function (int $offset, int $whence = SEEK_SET) use ($content, &$position): void {
                $target = match ($whence) {
                    SEEK_SET => $offset,
                    SEEK_CUR => $position + $offset,
                    SEEK_END => \strlen($content) + $offset,
                    default => -1,
                };

                if ($target < 0 || $target > \strlen($content)) {
                    throw new \RuntimeException('http-endpoint-fixture-stream-seek-invalid');
                }

                $position = $target;
            },
        );

        return $stream;
    }

    /** @param array<string, list<string>> $headers */
    private function response(int $status, array $headers, StreamInterface $stream): ResponseInterface
    {
        $response = ($this->stub)(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn($status);
        $response->method('getBody')->willReturn($stream);
        self::configureHeaders($response, $headers);
        $response->method('withHeader')->willReturnCallback(
            function (string $name, string|array $value) use ($status, $headers, $stream): ResponseInterface {
                $values = (array) $value;
                $this->mutations[] = ['header', $name, $values];
                foreach (\array_keys($headers) as $existing) {
                    if (\strcasecmp($name, $existing) === 0) {
                        unset($headers[$existing]);
                    }
                }
                $headers[$name] = $values;

                return $this->response($status, $headers, $stream);
            },
        );
        $response->method('withoutHeader')->willReturnCallback(
            function (string $name) use ($status, $headers, $stream): ResponseInterface {
                $this->headerRemovals[] = $name;
                foreach (\array_keys($headers) as $existing) {
                    if (\strcasecmp($name, $existing) === 0) {
                        unset($headers[$existing]);
                    }
                }

                return $this->response($status, $headers, $stream);
            },
        );
        $response->method('withBody')->willReturnCallback(
            function (StreamInterface $body) use ($status, $headers): ResponseInterface {
                $this->mutations[] = ['body', (string) $body];

                return $this->response($status, $headers, $body);
            },
        );

        return $response;
    }

    /** @param array<string, list<string>> $headers */
    public static function configureHeaders(object $message, array $headers): void
    {
        $lookup = \array_change_key_case($headers, CASE_LOWER);
        $message->method('getHeaders')->willReturn($headers);
        $message->method('getHeader')->willReturnCallback(
            static fn (string $name): array => $lookup[\strtolower($name)] ?? [],
        );
        $message->method('getHeaderLine')->willReturnCallback(
            static fn (string $name): string => \implode(', ', $lookup[\strtolower($name)] ?? []),
        );
        $message->method('hasHeader')->willReturnCallback(
            static fn (string $name): bool => isset($lookup[\strtolower($name)]),
        );
    }
}

final class SystemEndpointClockFactory
{
    public static function frozen(int $timestamp): FrozenClock
    {
        return new FrozenClock(new \DateTimeImmutable('@' . $timestamp));
    }
}

final class SystemEndpointRecordingClock implements ClockInterface
{
    public int $calls = 0;

    public function __construct(private readonly int $timestamp)
    {
    }

    public function now(): \DateTimeImmutable
    {
        ++$this->calls;

        return new \DateTimeImmutable('@' . $this->timestamp);
    }
}

final class SystemEndpointSequentialClock implements ClockInterface
{
    public int $calls = 0;

    /** @param list<int> $timestamps */
    public function __construct(private readonly array $timestamps)
    {
    }

    public function now(): \DateTimeImmutable
    {
        $timestamp = $this->timestamps[$this->calls++] ?? throw new \LogicException('http-endpoint-clock-exhausted');

        return new \DateTimeImmutable('@' . $timestamp);
    }
}

final class SystemEndpointThrowingClock implements ClockInterface
{
    public int $calls = 0;

    public ?\Throwable $failure = null;

    public function now(): \DateTimeImmutable
    {
        ++$this->calls;

        throw $this->failure ?? new \LogicException('http-endpoint-clock-failure-not-set');
    }
}

final class SystemEndpointRequestProbe
{
    /** @var list<array{string, string}> */
    public array $methodReplacements = [];

    public ?\Throwable $withMethodFailure = null;
}

final class SystemEndpointRecordingRouter implements RouterInterface
{
    public const string PATH = '/method-override/%2Fitem';

    /** @var list<string> */
    private const array METHODS = [
        'GET',
        'HEAD',
        'POST',
        'PUT',
        'PATCH',
        'DELETE',
        'OPTIONS',
    ];

    /** @var list<array{string, string, ?string}> */
    public array $matches = [];

    /** @var list<array{string, ?string}> */
    public array $allowedMethodsCalls = [];

    public function match(string $method, string $path, ?string $host = null): ?RouteMatch
    {
        $this->matches[] = [$method, $path, $host];

        if ($path !== self::PATH || !\in_array($method, self::METHODS, true)) {
            return null;
        }

        return new RouteMatch(
            'method-override',
            '/method-override/{item}',
            SystemEndpointRecordingAction::SERVICE_ID,
            ['item' => '%2Fitem'],
        );
    }

    public function allowedMethods(string $path, ?string $host = null): array
    {
        $this->allowedMethodsCalls[] = [$path, $host];

        return $path === self::PATH ? self::METHODS : [];
    }
}

final class SystemEndpointRecordingAction
{
    public const string SERVICE_ID = 'method-override.action';

    /** @var list<ServerRequestInterface> */
    public array $requests = [];

    /** @var list<array{present: bool, value: mixed}> */
    public array $responseFormats = [];

    public function __construct(private readonly ContextAccessorInterface $context)
    {
    }

    public function __invoke(ServerRequestInterface $request): array
    {
        $this->requests[] = $request;
        $present = $this->context->has(ContextKeys::HTTP_RESPONSE_FORMAT);
        $this->responseFormats[] = [
            'present' => $present,
            'value' => $present ? $this->context->get(ContextKeys::HTTP_RESPONSE_FORMAT) : null,
        ];

        return ['method' => $request->getMethod()];
    }
}

final class SystemEndpointRecordingTracer implements TracerPortInterface
{
    /** @var list<array{string, array<string, mixed>}> */
    public array $starts = [];

    /** @var list<SystemEndpointRecordingSpan> */
    public array $spans = [];

    public function __construct(
        private readonly bool $throwStart,
        private readonly bool $throwAttribute,
        private readonly bool $throwEnd,
    ) {
    }

    public function startSpan(string $name, array $attributes = []): SpanInterface
    {
        $this->starts[] = [$name, $attributes];

        if ($this->throwStart) {
            throw new \RuntimeException('http-endpoint-span-start-failure');
        }

        $span = new SystemEndpointRecordingSpan(
            $name,
            $attributes,
            $this->throwAttribute,
            $this->throwEnd,
        );
        $this->spans[] = $span;

        return $span;
    }

    public function inSpan(
        string $name,
        callable $callback,
        array $attributes = [],
    ): mixed {
        $span = $this->startSpan($name, $attributes);
        $primary = null;

        try {
            return $callback($span);
        } catch (\Throwable $throwable) {
            $primary = $throwable;
            $span->recordException($throwable);

            throw $throwable;
        } finally {
            try {
                $span->end();
            } catch (\Throwable $throwable) {
                if ($primary === null) {
                    throw $throwable;
                }
            }
        }
    }

    public function currentSpan(): ?SpanInterface
    {
        for ($index = \count($this->spans) - 1; $index >= 0; --$index) {
            if ($this->spans[$index]->endCalls === 0) {
                return $this->spans[$index];
            }
        }

        return null;
    }

    /** @return list<array{string, array<string, mixed>}> */
    public function startsFor(string $name): array
    {
        return \array_values(
            \array_filter(
                $this->starts,
                static fn (array $entry): bool => $entry[0] === $name,
            ),
        );
    }

    /** @return list<SystemEndpointRecordingSpan> */
    public function spansFor(string $name): array
    {
        return \array_values(
            \array_filter(
                $this->spans,
                static fn (SystemEndpointRecordingSpan $span): bool => $span->name() === $name,
            ),
        );
    }
}

final class SystemEndpointRecordingSpan implements SpanInterface
{
    /** @var list<array{string, mixed}> */
    public array $attributeUpdates = [];

    /** @var list<array{string, array<string, mixed>}> */
    public array $events = [];

    public int $exceptionCalls = 0;

    public int $endCalls = 0;

    /** @param array<string, mixed> $attributes */
    public function __construct(
        private readonly string $spanName,
        public array $attributes,
        private readonly bool $throwAttribute,
        private readonly bool $throwEnd,
    ) {
    }

    public function name(): string
    {
        return $this->spanName;
    }

    public function setAttribute(string $key, mixed $value): void
    {
        $this->attributeUpdates[] = [$key, $value];

        if ($this->throwAttribute) {
            throw new \RuntimeException('http-endpoint-span-attribute-failure');
        }

        $this->attributes[$key] = $value;
    }

    public function setAttributes(array $attributes): void
    {
        foreach ($attributes as $key => $value) {
            $this->setAttribute($key, $value);
        }
    }

    public function addEvent(string $name, array $attributes = []): void
    {
        $this->events[] = [$name, $attributes];
    }

    public function recordException(\Throwable $throwable, array $attributes = []): void
    {
        ++$this->exceptionCalls;
    }

    public function end(): void
    {
        ++$this->endCalls;

        if ($this->throwEnd) {
            throw new \RuntimeException('http-endpoint-span-end-failure');
        }
    }
}

final class SystemEndpointRecordingMeter implements MeterPortInterface
{
    /** @var list<array{string, int, array<string, mixed>}> */
    public array $increments = [];

    /** @var list<array{string, int, array<string, mixed>}> */
    public array $observations = [];

    public function __construct(private readonly bool $throws)
    {
    }

    public function increment(string $name, int $delta = 1, array $labels = []): void
    {
        $this->increments[] = [$name, $delta, $labels];
        if ($this->throws) {
            throw new \RuntimeException('http-endpoint-meter-failure');
        }
    }

    public function observe(string $name, int $value, array $labels = []): void
    {
        $this->observations[] = [$name, $value, $labels];
        if ($this->throws) {
            throw new \RuntimeException('http-endpoint-meter-failure');
        }
    }

    /** @return list<array{string, int, array<string, mixed>}> */
    public function incrementsFor(string $name): array
    {
        return \array_values(\array_filter($this->increments, static fn (array $entry): bool => $entry[0] === $name));
    }
}

final class SystemEndpointRecordingLogger extends AbstractLogger
{
    /** @var list<array{mixed, string, array<string, mixed>}> */
    public array $records = [];

    public function __construct(private readonly bool $throws)
    {
    }

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->records[] = [$level, (string) $message, $context];
        if ($this->throws) {
            throw new \RuntimeException('http-endpoint-logger-failure');
        }
    }

    /** @return list<array{mixed, string, array<string, mixed>}> */
    public function recordsFor(string $message): array
    {
        return \array_values(\array_filter($this->records, static fn (array $entry): bool => $entry[1] === $message));
    }
}

final class SystemEndpointRecordingReporter implements ErrorReporterPortInterface
{
    /** @var list<array{ErrorDescriptor, ?ErrorHandlingContext}> */
    public array $reports = [];

    public function report(ErrorDescriptor $descriptor, ?ErrorHandlingContext $context = null): void
    {
        $this->reports[] = [$descriptor, $context];
    }
}

/** Observe the canonical HTTP-to-Kernel UnitOfWork boundary, without running unrelated hooks. */
final class SystemEndpointKernelRuntime implements KernelRuntimeInterface
{
    /** @var list<UnitOfWorkHandle> */
    public array $begins = [];

    /** @var list<array{UnitOfWorkHandle, string, ?\Throwable}> */
    public array $completions = [];

    public function __construct(private readonly ContextStore $context)
    {
    }

    public function runUnitOfWork(string $type, callable $body, array $attributes = []): mixed
    {
        throw new \LogicException('http-endpoint-low-level-uow-required');
    }

    public function beginUnitOfWork(string $type, array $attributes = []): UnitOfWorkHandle
    {
        $id = SystemEndpointRuntimeFixture::CORRELATION_ID;
        $this->context->set(ContextKeys::CORRELATION_ID, $id);
        $this->context->set(ContextKeys::UOW_ID, $id);
        $this->context->set(ContextKeys::UOW_TYPE, $type);
        $handle = new UnitOfWorkHandle([
            'attributes' => $attributes,
            'correlationId' => $id,
            'type' => $type,
            'uowId' => $id,
        ]);
        $this->begins[] = $handle;

        return $handle;
    }

    public function afterUnitOfWork(
        UnitOfWorkHandle $handle,
        string $outcome,
        ?\Throwable $error = null,
        array $extensions = [],
    ): array {
        $this->completions[] = [$handle, $outcome, $error];
        $this->context->reset();

        return [];
    }
}

final class SystemEndpointEarlierMiddleware implements MiddlewareInterface
{
    public int $calls = 0;

    public function __construct(
        private readonly ResponseFactoryInterface $responses,
        private readonly StreamFactoryInterface $streams,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        ++$this->calls;

        return $this->responses->createResponse(202)
            ->withHeader('Content-Type', 'text/plain')
            ->withBody($this->streams->createStream('earlier response'));
    }
}
