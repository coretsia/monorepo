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

namespace Coretsia\Platform\Http\Tests\Integration;

use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Config\ConfigSourceType;
use Coretsia\Contracts\Config\ConfigValueSource;
use Coretsia\Contracts\Context\ContextAccessorInterface;
use Coretsia\Contracts\Context\ContextKeys;
use Coretsia\Contracts\Context\ContextWriterInterface;
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Contracts\Observability\CorrelationIdProviderInterface;
use Coretsia\Contracts\Observability\Errors\ExceptionMapperInterface;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Contracts\Routing\RouteMatch;
use Coretsia\Contracts\Routing\RouterInterface;
use Coretsia\Contracts\Runtime\KernelRuntimeInterface;
use Coretsia\Contracts\Runtime\UnitOfWorkHandle;
use Coretsia\Contracts\Security\SensitiveDataRedactorInterface;
use Coretsia\Contracts\Security\SensitiveKeyClassifierInterface;
use Coretsia\Foundation\Clock\FrozenClock;
use Coretsia\Foundation\Clock\SystemClock;
use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionSet;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException;
use Coretsia\Foundation\Container\Exception\ContainerException;
use Coretsia\Foundation\Context\ContextStore;
use Coretsia\Foundation\Filesystem\ScopedFileLock;
use Coretsia\Foundation\Id\IdGeneratorInterface;
use Coretsia\Foundation\Id\UlidGenerator;
use Coretsia\Foundation\Id\UuidGenerator;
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
use Coretsia\Kernel\Container\CompiledContainerFactory;
use Coretsia\Kernel\Container\ContainerCompiler;
use Coretsia\Kernel\Container\ContainerGraphCompletenessValidator;
use Coretsia\Kernel\Container\Exception\ContainerCompileFailedException;
use Coretsia\Kernel\Container\RuntimeContainerSeedSet;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModulePlanEntry;
use Coretsia\Kernel\Runtime\Driver\RuntimeDriverContributions;
use Coretsia\Kernel\Runtime\Driver\RuntimeDriverResolver;
use Coretsia\Kernel\Runtime\RuntimeDiagnosticsInput;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Platform\Errors\Provider\ErrorsServiceProvider;
use Coretsia\Platform\Http\Body\BoundedRequestBodyReader;
use Coretsia\Platform\Http\Console\MaintenanceDisableCommand;
use Coretsia\Platform\Http\Console\MaintenanceEnableCommand;
use Coretsia\Platform\Http\Console\MaintenanceStatusCommand;
use Coretsia\Platform\Http\Cors\CorsPolicy;
use Coretsia\Platform\Http\Cors\CorsRequestState;
use Coretsia\Platform\Http\Debug\DebugCacheHandler;
use Coretsia\Platform\Http\Debug\DebugConfigHandler;
use Coretsia\Platform\Http\Debug\DebugGuard;
use Coretsia\Platform\Http\Debug\DebugHeadersHandler;
use Coretsia\Platform\Http\Debug\DebugModuleListHandler;
use Coretsia\Platform\Http\Debug\DebugRouter;
use Coretsia\Platform\Http\Error\HttpExceptionMapper;
use Coretsia\Platform\Http\Exception\BadFormException;
use Coretsia\Platform\Http\Exception\DebugForbiddenException;
use Coretsia\Platform\Http\Exception\IntentionalErrorException;
use Coretsia\Platform\Http\HttpKernel;
use Coretsia\Platform\Http\HttpKernelInterface;
use Coretsia\Platform\Http\HttpsRedirect\HttpsRedirectPolicy;
use Coretsia\Platform\Http\Maintenance\MaintenanceMessage;
use Coretsia\Platform\Http\Maintenance\MaintenanceMiddleware;
use Coretsia\Platform\Http\Maintenance\MaintenanceStateStore;
use Coretsia\Platform\Http\MethodOverride\MethodOverridePolicy;
use Coretsia\Platform\Http\Middleware\ContentNegotiationMiddleware;
use Coretsia\Platform\Http\Middleware\CorsMiddleware;
use Coretsia\Platform\Http\Middleware\FormBodyParserMiddleware;
use Coretsia\Platform\Http\Middleware\HttpMiddlewareStackBuilder;
use Coretsia\Platform\Http\Middleware\HttpsRedirectMiddleware;
use Coretsia\Platform\Http\Middleware\JsonBodyParserMiddleware;
use Coretsia\Platform\Http\Middleware\MethodOverrideMiddleware;
use Coretsia\Platform\Http\Middleware\Pipeline;
use Coretsia\Platform\Http\Middleware\RequestBodySizeLimitMiddleware;
use Coretsia\Platform\Http\Middleware\RequestContextMiddleware;
use Coretsia\Platform\Http\Middleware\TraceContextMiddleware;
use Coretsia\Platform\Http\Middleware\TrustedHostMiddleware;
use Coretsia\Platform\Http\Middleware\TrustedProxyMiddleware;
use Coretsia\Platform\Http\Negotiation\ContentNegotiationPolicy;
use Coretsia\Platform\Http\Observability\HttpAccessLogWriter;
use Coretsia\Platform\Http\Observability\HttpRequestMetricsRecorder;
use Coretsia\Platform\Http\Observability\HttpRequestSpanRecorder;
use Coretsia\Platform\Http\Provider\HttpServiceFactory;
use Coretsia\Platform\Http\Provider\HttpServiceProvider;
use Coretsia\Platform\Http\Proxy\TrustedProxyPolicy;
use Coretsia\Platform\Http\Query\SingleQueryParameterReader;
use Coretsia\Platform\Http\RequestId\RequestIdPolicy;
use Coretsia\Platform\Http\Response\HttpResponseFinalizer;
use Coretsia\Platform\Http\Routing\FallbackResponses;
use Coretsia\Platform\Http\Routing\FallbackRouter;
use Coretsia\Platform\Http\Routing\FallbackRouterHandler;
use Coretsia\Platform\Http\Runtime\HttpRuntimeEntrypointGuard;
use Coretsia\Platform\Http\SecurityHeaders\SecurityHeadersPolicy;
use Coretsia\Platform\Http\Tests\Support\SystemEndpointRuntimeFixture;
use Coretsia\Platform\HttpApp\Middleware\ActionDispatchMiddleware;
use Coretsia\Platform\HttpApp\Middleware\RouterMiddleware;
use Coretsia\Platform\HttpApp\Provider\HttpAppServiceProvider;
use Coretsia\Platform\ProblemDetails\Adapter\ErrorDescriptorToProblemDetailsAdapter;
use Coretsia\Platform\ProblemDetails\Http\Middleware\HttpErrorHandlingMiddleware;
use Coretsia\Platform\ProblemDetails\Provider\ProblemDetailsServiceProvider;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsHtmlRenderer;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsJsonRenderer;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsRendererSelector;
use Coretsia\Platform\Redaction\Provider\RedactionServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Message\UriInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

final class HttpContainerSourceCompiledParityTest extends TestCase
{
    /** @var list<class-string> */
    private const array COMPLETION_SERVICES = [
        HttpResponseFinalizer::class,
        HttpRequestMetricsRecorder::class,
        HttpAccessLogWriter::class,
        HttpRequestSpanRecorder::class,
    ];

    /** @var list<class-string> */
    private const array TERMINAL_SERVICES = [
        FallbackResponses::class,
        FallbackRouter::class,
        FallbackRouterHandler::class,
        DebugGuard::class,
        DebugRouter::class,
        DebugHeadersHandler::class,
        DebugModuleListHandler::class,
        DebugConfigHandler::class,
        DebugCacheHandler::class,
    ];

    /** @var list<class-string> */
    private const array MAINTENANCE_COMMANDS = [
        MaintenanceEnableCommand::class,
        MaintenanceDisableCommand::class,
        MaintenanceStatusCommand::class,
    ];

    #[DataProvider('requestIdConfigurations')]
    public function testCanonicalSourceAndCompiledContainersResolveEquivalentHttpRuntimeAndTerminal(
        bool $requestIdEnabled,
    ): void {
        $config = self::requestIdConfig($requestIdEnabled);
        $config['http']['tracing']['enabled'] = false;
        $config['http']['context']['enrich']['enabled'] = false;
        $config['http']['request']['json']['enabled'] = false;
        $config['http']['correlation']['enabled'] = false;

        [$source, $compiled] = self::containers(self::definitions($config), $config);
        $stream = $this->createStub(StreamInterface::class);
        $stream->method('isSeekable')->willReturn(true);
        $stream->method('isReadable')->willReturn(true);
        $stream->method('tell')->willReturn(0);
        $stream->method('eof')->willReturn(true);
        HttpParityExternalFactory::$stream = $stream;

        try {
            foreach ([$source, $compiled] as $container) {
                $context = $container->get(ContextStore::class);
                $policy = $container->get(RequestIdPolicy::class);

                self::assertInstanceOf(ContextStore::class, $context);
                self::assertInstanceOf(RequestIdPolicy::class, $policy);
                self::assertSame($context, $container->get(ContextAccessorInterface::class));
                self::assertSame($context, $container->get(ContextWriterInterface::class));
                self::assertSame($policy, $container->get(RequestIdPolicy::class));
                self::assertInstanceOf(UuidGenerator::class, $container->get(IdGeneratorInterface::class));
                self::assertSame(
                    $container->get(UlidGenerator::class),
                    new \ReflectionProperty(RequestIdPolicy::class, 'generator')->getValue($policy),
                );
                self::assertSame(
                    $context,
                    new \ReflectionProperty(RequestIdPolicy::class, 'context')->getValue($policy),
                );
                self::assertSame(
                    $context,
                    new \ReflectionProperty(RequestIdPolicy::class, 'contextAccessor')->getValue($policy),
                );

                foreach (
                    [
                        'enabled' => $requestIdEnabled,
                        'headerName' => $config['http']['request_id']['header_name'],
                        'acceptFromUpstream' => $config['http']['request_id']['accept_from_upstream'],
                        'maxLength' => $config['http']['request_id']['max_length'],
                    ] as $property => $expected
                ) {
                    self::assertTrue(
                        new \ReflectionProperty(RequestIdPolicy::class, $property)->getValue($policy) === $expected,
                        'request-id-configuration-mismatch:' . $property,
                    );
                }

                self::assertFalse($context->has(ContextKeys::REQUEST_ID));

                $uri = $this->createStub(UriInterface::class);
                $uri->method('getPath')->willReturn('/unmatched');

                $request = $this->createStub(ServerRequestInterface::class);
                $request->method('getMethod')->willReturn('GET');
                $request->method('getUri')->willReturn($uri);
                $request->method('getBody')->willReturn($stream);
                $request->method('getHeader')->willReturn([]);
                $request->method('hasHeader')->willReturn(false);

                $response = $this->createMock(ResponseInterface::class);
                $response->method('getStatusCode')->willReturn(404);
                $response->expects(self::exactly(2))
                    ->method('withBody')
                    ->with(self::identicalTo($stream))
                    ->willReturnSelf();
                $response->expects(self::never())->method('withAddedHeader');
                $response->expects(self::never())->method('withoutHeader');
                HttpParityExternalFactory::$response = $response;

                $emittedRequestId = null;
                $expectedHeader = $config['http']['request_id']['header_name'];
                $finalized = $response;

                if ($requestIdEnabled) {
                    $finalized = $this->createMock(ResponseInterface::class);
                    $finalized->method('getStatusCode')->willReturn(404);
                    $finalized->expects(self::never())->method('withHeader');
                    $finalized->expects(self::never())->method('withAddedHeader');
                    $finalized->expects(self::never())->method('withoutHeader');
                    $finalized->method('getHeaderLine')->willReturnCallback(
                        static function (string $name) use ($expectedHeader, &$emittedRequestId): string {
                            return $name === $expectedHeader ? ($emittedRequestId ?? '') : '';
                        },
                    );

                    $response->expects(self::once())->method('withHeader')->willReturnCallback(
                        static function (string $name, mixed $value) use (
                            $context,
                            $policy,
                            $expectedHeader,
                            $finalized,
                            &$emittedRequestId,
                        ): ResponseInterface {
                            self::assertTrue($name === $expectedHeader, 'request-id-header-name-mismatch');
                            self::assertTrue(
                                \is_string($value)
                                && \preg_match('/\A[0-7][0-9A-HJKMNP-TV-Z]{25}\z/D', $value) === 1,
                                'request-id-not-canonical-ulid',
                            );
                            self::assertTrue(
                                $value === $context->get(ContextKeys::REQUEST_ID),
                                'request-id-context-header-mismatch',
                            );
                            self::assertTrue($value === $policy->current(), 'request-id-policy-header-mismatch');

                            $emittedRequestId = $value;

                            return $finalized;
                        },
                    );
                } else {
                    $response->expects(self::never())->method('withHeader');
                }

                $terminal = $container->get(RequestHandlerInterface::class);
                self::assertInstanceOf(FallbackRouterHandler::class, $terminal);
                self::assertSame(
                    $container->get(FallbackRouterHandler::class),
                    $terminal,
                );

                $clock = $container->get(ClockInterface::class);
                self::assertInstanceOf(SystemClock::class, $clock);
                self::assertSame($container->get(SystemClock::class), $clock);

                $this->assertTerminalServiceBindings(
                    $container,
                    $config['http']['metrics']['enabled'],
                );

                self::assertSame($response, $terminal->handle($request));

                $factory = $container->get(HttpParityExternalFactory::class);
                self::assertInstanceOf(HttpParityExternalFactory::class, $factory);
                self::assertSame(404, $factory->lastResponseCode);
                self::assertSame('', $factory->lastStreamContent);
                self::assertInstanceOf(
                    HttpMiddlewareStackBuilder::class,
                    $container->get(HttpMiddlewareStackBuilder::class),
                );
                self::assertInstanceOf(Pipeline::class, $container->get(Pipeline::class));

                foreach (self::COMPLETION_SERVICES as $id) {
                    self::assertInstanceOf($id, $container->get($id));
                }

                $kernel = $container->get(HttpKernelInterface::class);
                $finalizer = $container->get(HttpResponseFinalizer::class);

                self::assertInstanceOf(HttpKernel::class, $kernel);
                self::assertInstanceOf(HttpResponseFinalizer::class, $finalizer);
                self::assertSame($kernel, $container->get(HttpKernel::class));
                self::assertSame(
                    $policy,
                    new \ReflectionProperty(HttpKernel::class, 'requestIds')->getValue($kernel),
                );
                self::assertSame(
                    $policy,
                    new \ReflectionProperty(HttpResponseFinalizer::class, 'requestIds')->getValue($finalizer),
                );
                $securityHeaders = $container->get(SecurityHeadersPolicy::class);

                self::assertInstanceOf(SecurityHeadersPolicy::class, $securityHeaders);
                self::assertSame($securityHeaders, $container->get(SecurityHeadersPolicy::class));
                self::assertSame(
                    $securityHeaders,
                    new \ReflectionProperty(HttpResponseFinalizer::class, 'securityHeaders')->getValue($finalizer),
                );
                self::assertSame([], $securityHeaders->headers());
                self::assertSame(
                    $finalizer,
                    new \ReflectionProperty(HttpKernel::class, 'finalizer')->getValue($kernel),
                );

                $actual = $kernel->handle($request);
                self::assertTrue(
                    $actual === $finalized,
                    'http-finalized-response-identity-mismatch',
                );

                if ($requestIdEnabled) {
                    self::assertTrue(
                        \is_string($emittedRequestId)
                        && $actual->getHeaderLine($expectedHeader) === $emittedRequestId,
                        'request-id-final-response-mismatch',
                    );
                } else {
                    self::assertTrue($emittedRequestId === null, 'disabled-request-id-header-emitted');
                    self::assertFalse($context->has(ContextKeys::REQUEST_ID));
                }

                $runtime = $container->get(KernelRuntimeInterface::class);
                self::assertInstanceOf(HttpParityKernelRuntime::class, $runtime);
                self::assertSame(1, $runtime->begins);
                self::assertSame(1, $runtime->completions);
                self::assertSame('handled_error', $runtime->lastOutcome);
                self::assertSame(404, $actual->getStatusCode());
                self::assertSame(404, $factory->lastResponseCode);
                self::assertSame('', $factory->lastStreamContent);
            }
        } finally {
            HttpParityExternalFactory::$response = null;
            HttpParityExternalFactory::$stream = null;
        }
    }

    #[DataProvider('hardeningConfigurations')]
    public function testSourceAndCompiledContainersResolveEquivalentHardeningBehavior(
        bool $securityHeadersEnabled,
        bool $httpsRedirectEnabled,
    ): void {
        $config = self::requestIdConfig(false);
        $config['http']['tracing']['enabled'] = false;
        $config['http']['context']['enrich']['enabled'] = false;
        $config['http']['request']['json']['enabled'] = false;
        $config['http']['correlation']['enabled'] = false;

        $config['http']['security_headers'] = [
            'enabled' => $securityHeadersEnabled,
            'x_content_type_options' => 'nosniff',
            'x_frame_options' => 'sameorigin',
            'referrer_policy' => 'strict-origin',
            'permissions_policy' => 'geolocation=()',
            'csp' => "default-src 'none'",
        ];
        $config['http']['https_redirect'] = [
            'enabled' => $httpsRedirectEnabled,
            'status' => 307,
            'allow_methods' => ['GET'],
            'target_authority' => 'example.test:8443',
        ];

        [$source, $compiled] = self::containers(self::definitions($config), $config);

        $stream = $this->createStub(StreamInterface::class);
        $stream->method('isSeekable')->willReturn(true);
        $stream->method('isReadable')->willReturn(true);
        $stream->method('tell')->willReturn(0);
        $stream->method('eof')->willReturn(true);

        HttpParityExternalFactory::$stream = $stream;

        try {
            foreach ([$source, $compiled] as $container) {
                $securityHeaders = $container->get(SecurityHeadersPolicy::class);
                $httpsRedirect = $container->get(HttpsRedirectPolicy::class);
                $middleware = $container->get(HttpsRedirectMiddleware::class);

                self::assertInstanceOf(SecurityHeadersPolicy::class, $securityHeaders);
                self::assertInstanceOf(HttpsRedirectPolicy::class, $httpsRedirect);
                self::assertInstanceOf(HttpsRedirectMiddleware::class, $middleware);

                self::assertSame($securityHeaders, $container->get(SecurityHeadersPolicy::class));
                self::assertSame($httpsRedirect, $container->get(HttpsRedirectPolicy::class));
                self::assertSame($middleware, $container->get(HttpsRedirectMiddleware::class));

                self::assertSame(
                    $httpsRedirect,
                    new \ReflectionProperty(HttpsRedirectMiddleware::class, 'policy')->getValue($middleware),
                );

                $finalizer = $container->get(HttpResponseFinalizer::class);
                self::assertInstanceOf(HttpResponseFinalizer::class, $finalizer);
                self::assertSame($finalizer, $container->get(HttpResponseFinalizer::class));

                self::assertSame(
                    $securityHeaders,
                    new \ReflectionProperty(HttpResponseFinalizer::class, 'securityHeaders')->getValue($finalizer),
                );

                self::assertSame($httpsRedirectEnabled, $httpsRedirect->enabled());
                self::assertSame(307, $httpsRedirect->status());
                self::assertTrue($httpsRedirect->allowsMethod('GET'));
                self::assertFalse($httpsRedirect->allowsMethod('HEAD'));

                $expectedSecurityHeaders = $securityHeadersEnabled ? [
                    'X-Content-Type-Options' => 'nosniff',
                    'X-Frame-Options' => 'SAMEORIGIN',
                    'Referrer-Policy' => 'strict-origin',
                    'Permissions-Policy' => 'geolocation=()',
                    'Content-Security-Policy' => "default-src 'none'",
                ] : [];

                self::assertSame($expectedSecurityHeaders, $securityHeaders->headers());

                $pipeline = $container->get(Pipeline::class);
                self::assertInstanceOf(Pipeline::class, $pipeline);

                $resolvedMiddleware = new \ReflectionProperty(Pipeline::class, 'middleware')->getValue($pipeline);

                self::assertIsArray($resolvedMiddleware);
                self::assertSame(
                    $httpsRedirectEnabled,
                    \in_array($middleware, $resolvedMiddleware, true),
                );

                $uri = $this->createStub(UriInterface::class);
                $uri->method('getScheme')->willReturn('http');
                $uri->method('getPath')->willReturn('/resource%20name');
                $uri->method('getQuery')->willReturn('page=1');

                $request = $this->createStub(ServerRequestInterface::class);
                $request->method('getMethod')->willReturn('GET');
                $request->method('getUri')->willReturn($uri);
                $request->method('getBody')->willReturn($stream);
                $request->method('getHeader')->willReturn([]);
                $request->method('hasHeader')->willReturn(false);

                $status = $httpsRedirectEnabled ? 307 : 404;
                $expectedHeaders = $httpsRedirectEnabled ? [
                    'Location' => 'https://example.test:8443/resource%20name?page=1',
                ] : [];
                $expectedHeaders += $expectedSecurityHeaders;

                $response = $this->createMock(ResponseInterface::class);
                $response->method('getStatusCode')->willReturn($status);
                $response->expects(self::never())->method('withAddedHeader');
                $response->expects(self::never())->method('withoutHeader');
                $response->expects($httpsRedirectEnabled ? self::never() : self::once())
                    ->method('withBody')
                    ->with(self::identicalTo($stream))
                    ->willReturnSelf();

                $expectedMutations = [];
                foreach ($expectedHeaders as $name => $value) {
                    $expectedMutations[] = [$name, $value];
                }

                $index = 0;
                $response->expects(self::exactly(\count($expectedMutations)))
                    ->method('withHeader')
                    ->willReturnCallback(static function (string $name, mixed $value) use (
                        $expectedMutations,
                        $response,
                        &$index,
                    ): ResponseInterface {
                        self::assertTrue(isset($expectedMutations[$index]), 'unexpected-hardening-mutation');
                        self::assertTrue($name === $expectedMutations[$index][0], 'hardening-header-name-mismatch');
                        self::assertTrue($value === $expectedMutations[$index][1], 'hardening-header-value-mismatch');
                        ++$index;

                        return $response;
                    });

                HttpParityExternalFactory::$response = $response;

                $factory = $container->get(ResponseFactoryInterface::class);
                self::assertInstanceOf(HttpParityExternalFactory::class, $factory);

                $runtime = $container->get(KernelRuntimeInterface::class);
                self::assertInstanceOf(HttpParityKernelRuntime::class, $runtime);
                self::assertSame(0, $runtime->begins);

                $kernel = $container->get(HttpKernelInterface::class);
                self::assertInstanceOf(HttpKernel::class, $kernel);

                self::assertSame($response, $kernel->handle($request));
                self::assertSame($status, $factory->lastResponseCode);
                self::assertSame($status, $response->getStatusCode());
                self::assertSame(\count($expectedMutations), $index);
                self::assertSame(1, $runtime->begins);
                self::assertSame(1, $runtime->completions);
                self::assertSame($httpsRedirectEnabled ? 'success' : 'handled_error', $runtime->lastOutcome);
            }
        } finally {
            HttpParityExternalFactory::$response = null;
            HttpParityExternalFactory::$stream = null;
        }
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function hardeningConfigurations(): iterable
    {
        yield 'both-disabled' => [false, false];
        yield 'security-headers-only' => [true, false];
        yield 'https-redirect-only' => [false, true];
        yield 'both-enabled' => [true, true];
    }

    #[DataProvider('hardeningDescriptorConfigurations')]
    public function testProviderDescriptorsAndTagsHaveOneCanonicalSourceForBothContainerModes(
        bool $requestIdEnabled,
        bool $securityHeadersEnabled,
        bool $httpsRedirectEnabled,
    ): void {
        $config = self::requestIdConfig($requestIdEnabled);
        $config['http']['maintenance']['enabled'] = true;
        $config['http']['maintenance']['retry_after_default_seconds'] = 120;
        $config['http']['security_headers']['enabled'] = $securityHeadersEnabled;
        $config['http']['https_redirect']['enabled'] = $httpsRedirectEnabled;
        $config['http']['https_redirect']['target_authority'] = 'example.test:8443';
        $set = self::definitions($config);
        $operations = $set->toDescriptorStream();
        $graph = self::compiler()->compile($set)->toArray();
        self::assertNotEmpty($graph['services']);
        self::assertContains(RuntimePathContext::class, $set->requiredServiceIds());
        self::assertContains(ClockInterface::class, $set->requiredServiceIds());

        $httpDefinitions = new ContainerDefinitionBuilder();
        new HttpServiceProvider()->define($httpDefinitions, new ContainerDefinitionContext($config));
        $httpSet = $httpDefinitions->build();
        self::assertContains(ContextWriterInterface::class, $httpSet->requiredServiceIds());
        self::assertContains(ContextAccessorInterface::class, $httpSet->requiredServiceIds());
        self::assertNotContains(ContextStore::class, $httpSet->requiredServiceIds());
        $httpReferences = [$httpSet->requiredServiceIds(), $httpSet->toDescriptorStream()];
        \array_walk_recursive($httpReferences, static function (mixed $value): void {
            if (\is_string($value)) {
                self::assertNotSame(0, \strcasecmp(\ltrim($value, '\\'), ContextStore::class));
            }
        });

        self::assertArrayNotHasKey(RuntimePathContext::class, $graph['services']);
        self::assertArrayNotHasKey(RuntimePathContext::class, $graph['aliases']);

        foreach (
            [
                ModulePlan::class,
                RuntimeDiagnosticsInput::class,
                SensitiveDataRedactorInterface::class,
                SensitiveKeyClassifierInterface::class,
            ] as $id
        ) {
            self::assertContains($id, $set->requiredServiceIds());
        }

        foreach ([ModulePlan::class, RuntimeDiagnosticsInput::class] as $id) {
            self::assertArrayNotHasKey($id, $graph['services']);
            self::assertArrayNotHasKey($id, $graph['aliases']);
        }

        $expected = [
            RequestIdPolicy::class,
            RequestContextMiddleware::class,
            SecurityHeadersPolicy::class,
            HttpsRedirectPolicy::class,
            CorsPolicy::class,
            MethodOverridePolicy::class,
            ContentNegotiationPolicy::class,
            TrustedProxyPolicy::class,
            HttpsRedirectMiddleware::class,
            CorsMiddleware::class,
            MethodOverrideMiddleware::class,
            ContentNegotiationMiddleware::class,
            FormBodyParserMiddleware::class,
            MaintenanceStateStore::class,
            MaintenanceMiddleware::class,
            ...self::MAINTENANCE_COMMANDS,
            Pipeline::class,
            HttpKernel::class,
            ...self::COMPLETION_SERVICES,
            ...self::TERMINAL_SERVICES,
        ];

        $services = [];
        $allServiceDefinitions = [];
        $allServiceIds = [];
        $tags = [];
        $cliTags = [];
        $lifecycleTags = [];
        $contextStores = [];

        foreach ($operations as $operation) {
            $kind = $operation['kind'] ?? null;
            if (\in_array(
                $kind,
                ['service.class', 'service.factory.class-method', 'service.factory.service-method'],
                true,
            )) {
                $id = $operation['id'];
                $allServiceIds[] = $id;
                $allServiceDefinitions[$id] = $operation;
            }

            if (\in_array($kind, ['service.class', 'service.factory.class-method'], true)) {
                if (\in_array($operation['id'], $expected, true)) {
                    self::assertArrayNotHasKey($operation['id'], $services);
                    $services[$operation['id']] = $operation;
                }

                if ($kind === 'service.class' && \strcasecmp($operation['class'], ContextStore::class) === 0) {
                    $contextStores[] = $operation['id'];
                }
            }

            if (($operation['kind'] ?? null) !== 'tag') {
                continue;
            }

            self::assertNotContains(
                $operation['serviceId'],
                self::TERMINAL_SERVICES,
            );

            if (\str_starts_with($operation['tag'], 'http.middleware.')) {
                $tags[] = $operation;
                self::assertNotContains($operation['serviceId'], self::COMPLETION_SERVICES);
                self::assertNotSame(HttpKernel::class, $operation['serviceId']);
                self::assertNotSame(RequestIdPolicy::class, $operation['serviceId']);
                self::assertNotSame(SecurityHeadersPolicy::class, $operation['serviceId']);
                self::assertNotSame(HttpsRedirectPolicy::class, $operation['serviceId']);
                self::assertNotSame(MethodOverridePolicy::class, $operation['serviceId']);
                self::assertNotSame(ContentNegotiationPolicy::class, $operation['serviceId']);
                self::assertNotSame(ScopedFileLock::class, $operation['serviceId']);
                self::assertNotSame(MaintenanceStateStore::class, $operation['serviceId']);
                self::assertNotContains($operation['serviceId'], self::MAINTENANCE_COMMANDS);
            }

            if ($operation['tag'] === ReservedTags::CLI_COMMAND) {
                $id = $operation['serviceId'];

                self::assertArrayNotHasKey($id, $cliTags);

                $cliTags[$id] = [
                    'id' => $id,
                    'meta' => $operation['meta'],
                    'priority' => $operation['priority'],
                ];
            }

            if (\in_array(
                $operation['tag'],
                [ReservedTags::KERNEL_RESET, ReservedTags::KERNEL_STATEFUL],
                true,
            )) {
                $lifecycleTags[] = [$operation['tag'], $operation['serviceId']];
            }
        }

        self::assertCount(33, $services);
        self::assertCount(12, $tags);
        self::assertCount(3, $cliTags);
        self::assertSame([
            'arguments' => [],
            'class' => HttpExceptionMapper::class,
            'id' => HttpExceptionMapper::class,
            'kind' => 'service.class',
            'shared' => true,
        ], $allServiceDefinitions[HttpExceptionMapper::class]);

        self::assertSame([
            [
                'id' => HttpExceptionMapper::class,
                'meta' => [],
                'priority' => 100,
            ],
        ], $graph['tags'][ReservedTags::ERROR_MAPPER]);

        self::assertSame([
            'class' => HttpExceptionMapper::class,
        ], $graph['services'][HttpExceptionMapper::class]['construction']);
        self::assertSame([], $graph['services'][HttpExceptionMapper::class]['arguments']);
        self::assertTrue($graph['services'][HttpExceptionMapper::class]['shared']);

        self::assertNotContains(BoundedRequestBodyReader::class, $allServiceIds);
        self::assertNotContains(SingleQueryParameterReader::class, $allServiceIds);
        self::assertArrayNotHasKey(SingleQueryParameterReader::class, $graph['services']);
        self::assertArrayNotHasKey(SingleQueryParameterReader::class, $graph['aliases']);
        self::assertSame(
            [HttpExceptionMapper::class],
            \array_keys(
                \array_filter(
                    $allServiceDefinitions,
                    static fn (array $definition): bool => \is_a(
                        $definition['class'] ?? $definition['id'],
                        ExceptionMapperInterface::class,
                        true,
                    ),
                ),
            ),
        );
        self::assertNotContains(BadFormException::class, $allServiceIds);
        self::assertNotContains(CorsRequestState::class, $allServiceIds);
        self::assertSame(
            [],
            \array_values(
                \array_filter(
                    $allServiceIds,
                    static fn (string $id): bool => \str_ends_with($id, '\\CorsExceptionMapper'),
                ),
            ),
        );
        self::assertSame(
            [
                [TraceContextMiddleware::class, 940, ['toggle' => 'http.tracing.enabled']],
                [MaintenanceMiddleware::class, 910, ['toggle' => 'http.maintenance.enabled']],
                [TrustedProxyMiddleware::class, 890, ['toggle' => 'http.proxy.enabled']],
                [RequestContextMiddleware::class, 880, ['toggle' => 'http.context.enrich.enabled']],
                [TrustedHostMiddleware::class, 870, ['toggle' => 'http.hosts.enabled']],
                [HttpsRedirectMiddleware::class, 860, ['toggle' => 'http.https_redirect.enabled']],
                [CorsMiddleware::class, 850, ['toggle' => 'http.cors.enabled']],
                [RequestBodySizeLimitMiddleware::class, 840, []],
                [MethodOverrideMiddleware::class, 830, ['toggle' => 'http.method_override.enabled']],
                [ContentNegotiationMiddleware::class, 820, ['toggle' => 'http.negotiation.enabled']],
                [JsonBodyParserMiddleware::class, 810, ['toggle' => 'http.request.json.enabled']],
                [FormBodyParserMiddleware::class, 800, ['toggle' => 'http.request.form.enabled']],
            ],
            \array_map(
                static fn (array $tag): array => [$tag['serviceId'], $tag['priority'], $tag['meta']],
                $tags,
            ),
        );

        foreach ($tags as $tag) {
            self::assertSame(ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE, $tag['tag']);
        }

        $expectedCliTags = [];

        foreach (self::MAINTENANCE_COMMANDS as $id) {
            $options = $id::OPTIONS;

            foreach ($options as &$option) {
                \ksort($option, SORT_STRING);
            }
            unset($option);

            $expectedCliTags[$id] = [
                'id' => $id,
                'meta' => [
                    'arguments' => $id::ARGUMENTS,
                    'group' => $id::GROUP,
                    'hidden' => $id::HIDDEN,
                    'name' => $id::NAME,
                    'options' => $options,
                    'summary' => $id::SUMMARY,
                ],
                'priority' => 0,
            ];
        }

        self::assertSame($expectedCliTags, $cliTags);

        \ksort($expectedCliTags, SORT_STRING);

        self::assertSame(
            \array_values($expectedCliTags),
            $graph['tags'][ReservedTags::CLI_COMMAND],
        );

        self::assertSame([ContextStore::class], $contextStores);
        self::assertSame([
            [ReservedTags::KERNEL_RESET, ContextStore::class],
            [ReservedTags::KERNEL_STATEFUL, ContextStore::class],
        ], $lifecycleTags);

        foreach ($services as $id => $service) {
            if ($service['kind'] === 'service.factory.class-method') {
                self::assertSame('factory', $graph['services'][$id]['type']);
                self::assertSame([
                    'factory' => [
                        'class' => $service['factoryClass'],
                        'kind' => 'class-method',
                        'method' => $service['method'],
                    ],
                ], $graph['services'][$id]['construction']);
            } else {
                self::assertSame('class', $graph['services'][$id]['type']);
                self::assertSame([
                    'class' => $service['class'],
                ], $graph['services'][$id]['construction']);
            }

            self::assertTrue($service['shared']);
            self::assertTrue($graph['services'][$id]['shared']);
            self::assertSame($service['arguments'], $graph['services'][$id]['arguments']);
        }

        $ref = static fn (string $id): array => ContainerValueReference::service($id)->toArray();
        self::assertSame(
            RequestBodySizeLimitMiddleware::class,
            $allServiceDefinitions[RequestBodySizeLimitMiddleware::class]['class'],
        );
        self::assertSame([
            $ref(StreamFactoryInterface::class),
            $config['http']['request']['max_body_bytes'],
        ], $allServiceDefinitions[RequestBodySizeLimitMiddleware::class]['arguments']);

        self::assertSame(
            JsonBodyParserMiddleware::class,
            $allServiceDefinitions[JsonBodyParserMiddleware::class]['class'],
        );
        self::assertSame([
            $ref(StreamFactoryInterface::class),
            $config['http']['request']['json']['enabled'],
            $config['http']['request']['json']['max_depth'],
            $config['http']['request']['max_body_bytes'],
        ], $allServiceDefinitions[JsonBodyParserMiddleware::class]['arguments']);

        self::assertSame([
            'class' => RequestBodySizeLimitMiddleware::class,
        ], $graph['services'][RequestBodySizeLimitMiddleware::class]['construction']);
        self::assertSame(
            $allServiceDefinitions[RequestBodySizeLimitMiddleware::class]['arguments'],
            $graph['services'][RequestBodySizeLimitMiddleware::class]['arguments'],
        );

        self::assertSame([
            'class' => JsonBodyParserMiddleware::class,
        ], $graph['services'][JsonBodyParserMiddleware::class]['construction']);
        self::assertSame(
            $allServiceDefinitions[JsonBodyParserMiddleware::class]['arguments'],
            $graph['services'][JsonBodyParserMiddleware::class]['arguments'],
        );
        self::assertSame('service.factory.class-method', $services[Pipeline::class]['kind']);
        self::assertSame(HttpServiceFactory::class, $services[Pipeline::class]['factoryClass']);
        self::assertSame('pipeline', $services[Pipeline::class]['method']);
        self::assertSame([
            $ref(ContainerInterface::class),
            $ref(ConfigRepositoryInterface::class),
            $ref(HttpMiddlewareStackBuilder::class),
            $ref(RequestHandlerInterface::class),
            $ref(ModulePlan::class),
        ], $services[Pipeline::class]['arguments']);

        $requestId = $config['http']['request_id'];
        $terminalArguments = [
            FallbackResponses::class => [
                $ref(ResponseFactoryInterface::class),
                $ref(StreamFactoryInterface::class),
            ],
            FallbackRouter::class => [
                $ref(FallbackResponses::class),
                $ref(ClockInterface::class),
                $ref(MeterPortInterface::class),
                $config['http']['metrics']['enabled'],
                $ref(DebugRouter::class),
            ],
            FallbackRouterHandler::class => [
                $ref(FallbackRouter::class),
                $ref(FallbackResponses::class),
            ],
            DebugHeadersHandler::class => [
                $ref(SensitiveDataRedactorInterface::class),
                $ref(FallbackResponses::class),
            ],
            DebugModuleListHandler::class => [
                $ref(ModulePlan::class),
                $ref(FallbackResponses::class),
            ],
            DebugConfigHandler::class => [
                $ref(ConfigRepositoryInterface::class),
                $ref(DebugGuard::class),
                $ref(SensitiveDataRedactorInterface::class),
                $ref(SensitiveKeyClassifierInterface::class),
                $ref(FallbackResponses::class),
            ],
            DebugCacheHandler::class => [
                $ref(RuntimeDiagnosticsInput::class),
                $ref(FallbackResponses::class),
            ],
            DebugRouter::class => [
                $ref(DebugGuard::class),
                $ref(DebugHeadersHandler::class),
                $ref(DebugModuleListHandler::class),
                $ref(DebugConfigHandler::class),
                $ref(DebugCacheHandler::class),
                $ref(MeterPortInterface::class),
                $ref(LoggerInterface::class),
                $config['http']['metrics']['enabled'],
                $config['http']['access_log']['enabled'],
            ],
        ];

        foreach ($terminalArguments as $id => $arguments) {
            self::assertSame([
                'arguments' => $arguments,
                'class' => $id,
                'id' => $id,
                'kind' => 'service.class',
                'shared' => true,
            ], $services[$id]);
        }

        $maintenanceArguments = [
            MaintenanceStateStore::class => [
                $ref(RuntimePathContext::class),
                $ref(ScopedFileLock::class),
            ],
            MaintenanceMiddleware::class => [
                $ref(MaintenanceStateStore::class),
                $ref(ResponseFactoryInterface::class),
                $ref(StreamFactoryInterface::class),
                $ref(MeterPortInterface::class),
                $ref(LoggerInterface::class),
                $config['http']['maintenance']['enabled'],
                $config['http']['maintenance']['retry_after_default_seconds'],
                $config['http']['metrics']['enabled'],
                $config['http']['access_log']['enabled'],
            ],
            MaintenanceEnableCommand::class => [
                $ref(MaintenanceStateStore::class),
            ],
            MaintenanceDisableCommand::class => [
                $ref(MaintenanceStateStore::class),
            ],
            MaintenanceStatusCommand::class => [
                $ref(MaintenanceStateStore::class),
            ],
        ];

        foreach ($maintenanceArguments as $id => $arguments) {
            self::assertSame([
                'arguments' => $arguments,
                'class' => $id,
                'id' => $id,
                'kind' => 'service.class',
                'shared' => true,
            ], $services[$id]);
        }

        self::assertSame(RequestIdPolicy::class, $services[RequestIdPolicy::class]['class']);
        self::assertSame([
            $ref(ContextWriterInterface::class),
            $ref(ContextAccessorInterface::class),
            $ref(UlidGenerator::class),
            $requestId['enabled'],
            $requestId['header_name'],
            $requestId['accept_from_upstream'],
            $requestId['max_length'],
        ], $services[RequestIdPolicy::class]['arguments']);
        self::assertSame(RequestContextMiddleware::class, $services[RequestContextMiddleware::class]['class']);
        self::assertSame([
            $ref(ContextWriterInterface::class),
            $config['http']['context']['enrich']['enabled'],
            $config['http']['proxy']['enabled'],
        ], $services[RequestContextMiddleware::class]['arguments']);

        foreach (
            [
                SecurityHeadersPolicy::class => 'securityHeaders',
                HttpsRedirectPolicy::class => 'httpsRedirect',
                CorsPolicy::class => 'corsPolicy',
                MethodOverridePolicy::class => 'methodOverridePolicy',
                ContentNegotiationPolicy::class => 'contentNegotiationPolicy',
                TrustedProxyPolicy::class => 'trustedProxy',
            ] as $id => $method
        ) {
            self::assertSame('service.factory.class-method', $services[$id]['kind']);
            self::assertSame(HttpServiceFactory::class, $services[$id]['factoryClass']);
            self::assertSame($method, $services[$id]['method']);
            self::assertSame([
                $ref(ConfigRepositoryInterface::class),
            ], $services[$id]['arguments']);
        }

        self::assertSame('service.factory.class-method', $services[DebugGuard::class]['kind']);
        self::assertSame(HttpServiceFactory::class, $services[DebugGuard::class]['factoryClass']);
        self::assertSame('debugGuard', $services[DebugGuard::class]['method']);
        self::assertSame([
            $ref(ConfigRepositoryInterface::class),
            $ref(RuntimeDiagnosticsInput::class),
            $ref(ModulePlan::class),
            $ref(TrustedProxyPolicy::class),
        ], $services[DebugGuard::class]['arguments']);

        self::assertSame(
            HttpsRedirectMiddleware::class,
            $services[HttpsRedirectMiddleware::class]['class'],
        );

        self::assertSame([
            $ref(HttpsRedirectPolicy::class),
            $ref(ResponseFactoryInterface::class),
            $ref(MeterPortInterface::class),
            $ref(LoggerInterface::class),
            $config['http']['proxy']['enabled'],
            $config['http']['metrics']['enabled'],
            $config['http']['access_log']['enabled'],
        ], $services[HttpsRedirectMiddleware::class]['arguments']);

        self::assertSame(FormBodyParserMiddleware::class, $services[FormBodyParserMiddleware::class]['class']);
        self::assertSame([
            $ref(StreamFactoryInterface::class),
            $config['http']['request']['form']['enabled'],
            $config['http']['request']['form']['max_fields'],
            $config['http']['request']['form']['max_depth'],
            $config['http']['request']['max_body_bytes'],
        ], $services[FormBodyParserMiddleware::class]['arguments']);

        self::assertSame([
            'arguments' => [
                $ref(MethodOverridePolicy::class),
                $ref(CorsPolicy::class),
                $ref(HttpsRedirectPolicy::class),
                $ref(TracerPortInterface::class),
                $ref(MeterPortInterface::class),
                $ref(LoggerInterface::class),
                $config['http']['proxy']['enabled'],
                $config['http']['tracing']['enabled'],
                $config['http']['metrics']['enabled'],
                $config['http']['access_log']['enabled'],
            ],
            'class' => MethodOverrideMiddleware::class,
            'id' => MethodOverrideMiddleware::class,
            'kind' => 'service.class',
            'shared' => true,
        ], $services[MethodOverrideMiddleware::class]);

        self::assertSame([
            'arguments' => [
                $ref(ContentNegotiationPolicy::class),
                $ref(ContextWriterInterface::class),
                $ref(TracerPortInterface::class),
                $ref(MeterPortInterface::class),
                $ref(LoggerInterface::class),
                $config['http']['tracing']['enabled'],
                $config['http']['metrics']['enabled'],
                $config['http']['access_log']['enabled'],
            ],
            'class' => ContentNegotiationMiddleware::class,
            'id' => ContentNegotiationMiddleware::class,
            'kind' => 'service.class',
            'shared' => true,
        ], $services[ContentNegotiationMiddleware::class]);

        self::assertSame(CorsMiddleware::class, $services[CorsMiddleware::class]['class']);
        self::assertSame([
            $ref(CorsPolicy::class),
            $ref(ResponseFactoryInterface::class),
            $ref(StreamFactoryInterface::class),
            $ref(TracerPortInterface::class),
            $ref(MeterPortInterface::class),
            $ref(LoggerInterface::class),
            $config['http']['tracing']['enabled'],
            $config['http']['metrics']['enabled'],
            $config['http']['access_log']['enabled'],
        ], $services[CorsMiddleware::class]['arguments']);

        self::assertSame([
            $ref(CorrelationIdProviderInterface::class),
            true,
            'X-Correlation-Id',
            $ref(RequestIdPolicy::class),
            $ref(SecurityHeadersPolicy::class),
        ], $services[HttpResponseFinalizer::class]['arguments']);

        self::assertSame([
            $ref(KernelRuntimeInterface::class),
            $ref(Stopwatch::class),
            $ref(Pipeline::class),
            ...\array_map($ref, self::COMPLETION_SERVICES),
            $ref(RequestIdPolicy::class),
            $ref(CorsPolicy::class),
        ], $services[HttpKernel::class]['arguments']);

        self::assertSame(UuidGenerator::class, $graph['aliases'][IdGeneratorInterface::class]);
        self::assertSame(ContextStore::class, $graph['aliases'][ContextAccessorInterface::class]);
        self::assertSame(ContextStore::class, $graph['aliases'][ContextWriterInterface::class]);
        self::assertSame(
            FallbackRouterHandler::class,
            $graph['aliases'][RequestHandlerInterface::class],
        );
        self::assertSame(
            SystemClock::class,
            $graph['aliases'][ClockInterface::class],
        );

        foreach ($graph['tags'] as $taggedServices) {
            foreach ($taggedServices as $taggedService) {
                self::assertNotContains(
                    $taggedService['id'],
                    self::TERMINAL_SERVICES,
                );
            }
        }

        $compiledContextStores = [];
        foreach ($graph['services'] as $id => $service) {
            if (\strcasecmp($service['construction']['class'] ?? '', ContextStore::class) === 0) {
                $compiledContextStores[] = $id;
            }
        }

        self::assertSame([ContextStore::class], $compiledContextStores);
        self::assertTrue($graph['services'][ContextStore::class]['shared']);

        $compiledMiddlewareTags = \array_filter(
            $graph['tags'],
            static fn (string $tag): bool => \str_starts_with($tag, 'http.middleware.'),
            ARRAY_FILTER_USE_KEY,
        );

        self::assertSame([
            ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE => \array_map(
                static fn (array $tag): array => [
                    'id' => $tag['serviceId'],
                    'meta' => $tag['meta'],
                    'priority' => $tag['priority'],
                ],
                $tags,
            ),
        ], $compiledMiddlewareTags);

        $expectedContextStoreRegistration = [
            [
                'id' => ContextStore::class,
                'meta' => [],
                'priority' => 0,
            ],
        ];

        self::assertSame(
            $expectedContextStoreRegistration,
            $graph['tags'][ReservedTags::KERNEL_RESET],
        );
        self::assertSame(
            $expectedContextStoreRegistration,
            $graph['tags'][ReservedTags::KERNEL_STATEFUL],
        );

        $opposite = $config;
        $opposite['http']['request_id']['enabled'] = !$requestIdEnabled;
        $opposite['http']['security_headers']['enabled'] = !$securityHeadersEnabled;
        $opposite['http']['https_redirect']['enabled'] = !$httpsRedirectEnabled;
        $opposite['http']['maintenance']['enabled'] = false;
        $opposite['http']['method_override']['enabled'] = !$config['http']['method_override']['enabled'];
        $opposite['http']['negotiation']['enabled'] = !$config['http']['negotiation']['enabled'];
        $oppositeGraph = self::compiler()->compile(self::definitions($opposite))->toArray();

        self::assertSame(\array_keys($graph['services']), \array_keys($oppositeGraph['services']));
        self::assertSame($graph['aliases'], $oppositeGraph['aliases']);
        self::assertSame($graph['parameters'], $oppositeGraph['parameters']);
        self::assertSame($graph['tags'], $oppositeGraph['tags']);

        $expectedServices = $graph['services'];
        $expectedServices[RequestIdPolicy::class]['arguments'][3] = !$requestIdEnabled;
        $expectedServices[MaintenanceMiddleware::class]['arguments'][5] = false;

        self::assertSame($expectedServices, $oppositeGraph['services']);

        self::assertSame(HttpParityExternalFactory::class, $graph['aliases'][ResponseFactoryInterface::class]);
        self::assertSame(HttpParityExternalFactory::class, $graph['aliases'][StreamFactoryInterface::class]);
    }

    public function testSourceAndCompiledContainersResolveSharedCorsPolicyAndTargetLocalFormConfiguration(): void
    {
        $config = self::config();
        $config['http']['cors'] = [
            'enabled' => true,
            'allowed_origins' => ['https://target.example.test'],
            'allowed_methods' => ['GET', 'POST'],
            'allowed_headers' => ['Authorization', 'Content-Type'],
            'exposed_headers' => ['X-Target-Visible'],
            'allow_credentials' => true,
            'max_age' => 321,
        ];
        $config['http']['request']['max_body_bytes'] = 4096;
        $config['http']['request']['form'] = [
            'enabled' => true,
            'max_fields' => 37,
            'max_depth' => 7,
        ];
        $config['http']['request']['json']['enabled'] = true;
        $config['http']['https_redirect']['enabled'] = true;
        $config['http']['https_redirect']['target_authority'] = 'target.example.test';

        [$source, $compiled] = self::containers(self::definitions($config), $config);

        $preflight = $this->createStub(ServerRequestInterface::class);
        $preflight->method('getMethod')->willReturn('OPTIONS');
        $preflight->method('getHeader')->willReturnCallback(
            static fn (string $name): array => match (\strtolower($name)) {
                'origin' => ['https://target.example.test'],
                'access-control-request-method' => ['POST'],
                'access-control-request-headers' => ['Content-Type, Authorization'],
                default => [],
            },
        );

        $simple = $this->createStub(ServerRequestInterface::class);
        $simple->method('getMethod')->willReturn('GET');
        $simple->method('getHeader')->willReturnCallback(
            static fn (string $name): array => \strtolower($name) === 'origin'
                ? ['https://target.example.test']
                : [],
        );

        $resolved = [];

        foreach ([$source, $compiled] as $container) {
            $policy = $container->get(CorsPolicy::class);
            $corsMiddleware = $container->get(CorsMiddleware::class);
            $formParser = $container->get(FormBodyParserMiddleware::class);
            $kernel = $container->get(HttpKernel::class);

            self::assertInstanceOf(CorsPolicy::class, $policy);
            self::assertTrue($policy->enabled());
            self::assertInstanceOf(CorsMiddleware::class, $corsMiddleware);
            self::assertInstanceOf(FormBodyParserMiddleware::class, $formParser);
            self::assertInstanceOf(HttpKernel::class, $kernel);
            self::assertSame(
                $policy,
                new \ReflectionProperty(CorsMiddleware::class, 'policy')->getValue($corsMiddleware),
            );
            self::assertSame(
                $policy,
                new \ReflectionProperty(HttpKernel::class, 'corsPolicy')->getValue($kernel),
            );

            self::assertSame('preflight', $policy->operation($preflight));
            $preflightHeaders = $policy->evaluate($preflight, 'preflight');
            self::assertSame([
                'Access-Control-Allow-Origin' => 'https://target.example.test',
                'Access-Control-Allow-Credentials' => 'true',
                'Access-Control-Allow-Methods' => 'POST',
                'Access-Control-Allow-Headers' => 'authorization, content-type',
                'Access-Control-Max-Age' => '321',
            ], $preflightHeaders);

            self::assertSame('simple', $policy->operation($simple));
            $simpleHeaders = $policy->evaluate($simple, 'simple');
            self::assertSame([
                'Access-Control-Allow-Origin' => 'https://target.example.test',
                'Access-Control-Allow-Credentials' => 'true',
                'Access-Control-Expose-Headers' => 'x-target-visible',
            ], $simpleHeaders);

            $formConfiguration = [
                'enabled' => new \ReflectionProperty(FormBodyParserMiddleware::class, 'enabled')
                    ->getValue($formParser),
                'maxFields' => new \ReflectionProperty(FormBodyParserMiddleware::class, 'maxFields')
                    ->getValue($formParser),
                'maxDepth' => new \ReflectionProperty(FormBodyParserMiddleware::class, 'maxDepth')
                    ->getValue($formParser),
                'maxBodyBytes' => new \ReflectionProperty(FormBodyParserMiddleware::class, 'maxBodyBytes')
                    ->getValue($formParser),
            ];
            self::assertSame([
                'enabled' => true,
                'maxFields' => 37,
                'maxDepth' => 7,
                'maxBodyBytes' => 4096,
            ], $formConfiguration);

            $pipeline = $container->get(Pipeline::class);
            $middleware = new \ReflectionProperty(Pipeline::class, 'middleware')->getValue($pipeline);
            $ids = \array_map(static fn (object $instance): string => $instance::class, $middleware);
            $httpsRedirectIndex = \array_search(HttpsRedirectMiddleware::class, $ids, true);
            $corsIndex = \array_search(CorsMiddleware::class, $ids, true);
            $bodyLimitIndex = \array_search(RequestBodySizeLimitMiddleware::class, $ids, true);
            $jsonIndex = \array_search(JsonBodyParserMiddleware::class, $ids, true);
            $formIndex = \array_search(FormBodyParserMiddleware::class, $ids, true);

            self::assertIsInt($httpsRedirectIndex);
            self::assertIsInt($corsIndex);
            self::assertIsInt($bodyLimitIndex);
            self::assertIsInt($jsonIndex);
            self::assertIsInt($formIndex);
            self::assertTrue($httpsRedirectIndex < $corsIndex);
            self::assertTrue($corsIndex < $bodyLimitIndex);
            self::assertTrue($bodyLimitIndex < $jsonIndex);
            self::assertTrue($jsonIndex < $formIndex);

            $resolved[] = [$preflightHeaders, $simpleHeaders, $formConfiguration, $ids];
        }

        self::assertSame($resolved[0], $resolved[1]);
    }

    public function testCorsJsonAndFormParticipationIsIndependentInSourceAndCompiledContainers(): void
    {
        foreach ([false, true] as $corsEnabled) {
            foreach ([false, true] as $jsonEnabled) {
                foreach ([false, true] as $formEnabled) {
                    $config = self::config();
                    $config['http']['cors']['enabled'] = $corsEnabled;
                    $config['http']['request']['json']['enabled'] = $jsonEnabled;
                    $config['http']['request']['form']['enabled'] = $formEnabled;

                    [$source, $compiled] = self::containers(self::definitions($config), $config);
                    $sequences = [];

                    foreach ([$source, $compiled] as $container) {
                        self::assertInstanceOf(CorsMiddleware::class, $container->get(CorsMiddleware::class));
                        self::assertInstanceOf(
                            FormBodyParserMiddleware::class,
                            $container->get(FormBodyParserMiddleware::class),
                        );

                        $pipeline = $container->get(Pipeline::class);
                        $middleware = new \ReflectionProperty(Pipeline::class, 'middleware')->getValue($pipeline);
                        $ids = \array_map(static fn (object $instance): string => $instance::class, $middleware);
                        $sequences[] = $ids;

                        self::assertSame($corsEnabled, \in_array(CorsMiddleware::class, $ids, true));
                        self::assertSame($jsonEnabled, \in_array(JsonBodyParserMiddleware::class, $ids, true));
                        self::assertSame($formEnabled, \in_array(FormBodyParserMiddleware::class, $ids, true));

                        $bodyLimitIndex = \array_search(RequestBodySizeLimitMiddleware::class, $ids, true);
                        self::assertIsInt($bodyLimitIndex);

                        if ($corsEnabled) {
                            $corsIndex = \array_search(CorsMiddleware::class, $ids, true);
                            self::assertIsInt($corsIndex);
                            self::assertTrue($corsIndex < $bodyLimitIndex);
                        }

                        if ($formEnabled) {
                            $formIndex = \array_search(FormBodyParserMiddleware::class, $ids, true);
                            self::assertIsInt($formIndex);
                            self::assertTrue($bodyLimitIndex < $formIndex);

                            if ($jsonEnabled) {
                                $jsonIndex = \array_search(JsonBodyParserMiddleware::class, $ids, true);
                                self::assertIsInt($jsonIndex);
                                self::assertTrue($jsonIndex < $formIndex);
                            }
                        }
                    }

                    self::assertSame($sequences[0], $sequences[1]);
                }
            }
        }
    }

    #[DataProvider('middlewarePolicyParticipation')]
    public function testSourceAndCompiledContainersResolveSharedMethodOverridePolicyAndParticipation(
        bool $enabled,
        bool $manual,
    ): void {
        $config = self::config();
        $config['http']['method_override'] = [
            'enabled' => $enabled,
            'allow_from_headers' => false,
            'allow_from_query' => true,
            'only_if_original_post' => false,
            'allowed_methods' => ['PATCH'],
            'param_name' => '_target',
            'header_name' => 'X-Target-Method',
        ];
        $config['http']['https_redirect']['enabled'] = false;
        $config['http']['proxy']['enabled'] = true;
        $config['http']['tracing']['enabled'] = false;
        $config['http']['metrics']['enabled'] = true;
        $config['http']['access_log']['enabled'] = false;
        $config['http']['request']['json']['enabled'] = true;
        $config['http']['request']['form']['enabled'] = true;

        if ($manual) {
            $config['http']['middleware']['system_pre'] = [MethodOverrideMiddleware::class];
        }

        [$source, $compiled] = self::containers(self::definitions($config), $config);
        $sequences = [];

        foreach ([$source, $compiled] as $container) {
            $pipeline = $container->get(Pipeline::class);
            $policy = $container->get(MethodOverridePolicy::class);
            $override = $container->get(MethodOverrideMiddleware::class);
            $cors = $container->get(CorsPolicy::class);
            $redirect = $container->get(HttpsRedirectPolicy::class);

            self::assertInstanceOf(Pipeline::class, $pipeline);
            self::assertInstanceOf(MethodOverridePolicy::class, $policy);
            self::assertInstanceOf(MethodOverrideMiddleware::class, $override);
            self::assertInstanceOf(CorsPolicy::class, $cors);
            self::assertInstanceOf(HttpsRedirectPolicy::class, $redirect);

            self::assertSame($policy, $container->get(MethodOverridePolicy::class));
            self::assertSame($override, $container->get(MethodOverrideMiddleware::class));
            self::assertSame($cors, $container->get(CorsPolicy::class));
            self::assertSame($redirect, $container->get(HttpsRedirectPolicy::class));
            self::assertSame($enabled, $policy->enabled());
            self::assertFalse($redirect->enabled());

            foreach (
                [
                    'enabled' => $enabled,
                    'allowFromHeaders' => false,
                    'allowFromQuery' => true,
                    'onlyIfOriginalPost' => false,
                    'allowedMethods' => ['PATCH' => true],
                    'paramName' => '_target',
                    'headerName' => 'X-Target-Method',
                ] as $property => $expected
            ) {
                self::assertSame(
                    $expected,
                    new \ReflectionProperty(MethodOverridePolicy::class, $property)->getValue($policy),
                );
            }

            foreach (
                [
                    'policy' => $policy,
                    'corsPolicy' => $cors,
                    'httpsRedirectPolicy' => $redirect,
                    'tracer' => $container->get(TracerPortInterface::class),
                    'meter' => $container->get(MeterPortInterface::class),
                    'logger' => $container->get(LoggerInterface::class),
                    'proxyEnabled' => true,
                    'tracingEnabled' => false,
                    'metricsEnabled' => true,
                    'accessLogEnabled' => false,
                ] as $property => $expected
            ) {
                self::assertSame(
                    $expected,
                    new \ReflectionProperty(MethodOverrideMiddleware::class, $property)->getValue($override),
                );
            }

            self::assertSame(
                $cors,
                new \ReflectionProperty(CorsMiddleware::class, 'policy')
                    ->getValue($container->get(CorsMiddleware::class)),
            );
            self::assertSame(
                $redirect,
                new \ReflectionProperty(HttpsRedirectMiddleware::class, 'policy')
                    ->getValue($container->get(HttpsRedirectMiddleware::class)),
            );

            $mapper = $container->get(HttpExceptionMapper::class);
            self::assertInstanceOf(HttpExceptionMapper::class, $mapper);
            self::assertSame($mapper, $container->get(HttpExceptionMapper::class));

            $middleware = new \ReflectionProperty(Pipeline::class, 'middleware')->getValue($pipeline);
            $ids = \array_map(static fn (object $instance): string => $instance::class, $middleware);
            $sequences[] = $ids;

            $bodyLimitIndex = \array_search(RequestBodySizeLimitMiddleware::class, $ids, true);
            $overrideIndex = \array_search(MethodOverrideMiddleware::class, $ids, true);
            $jsonIndex = \array_search(JsonBodyParserMiddleware::class, $ids, true);
            $formIndex = \array_search(FormBodyParserMiddleware::class, $ids, true);

            self::assertIsInt($bodyLimitIndex);
            self::assertIsInt($jsonIndex);
            self::assertIsInt($formIndex);
            self::assertTrue($bodyLimitIndex < $jsonIndex);
            self::assertTrue($jsonIndex < $formIndex);
            self::assertNotContains(HttpsRedirectMiddleware::class, $ids);

            $selected = $enabled || $manual;

            self::assertCount(
                $selected ? 1 : 0,
                \array_keys($ids, MethodOverrideMiddleware::class, true),
            );

            if ($selected) {
                self::assertIsInt($overrideIndex);
                self::assertSame($override, $middleware[$overrideIndex]);

                if ($enabled) {
                    self::assertTrue($bodyLimitIndex < $overrideIndex);
                    self::assertTrue($overrideIndex < $jsonIndex);
                } else {
                    self::assertTrue($formIndex < $overrideIndex);
                }
            } else {
                self::assertFalse($overrideIndex);
            }

            $uri = $this->createStub(UriInterface::class);
            $uri->method('getQuery')->willReturn('_target=patch');

            $replacement = $this->createStub(ServerRequestInterface::class);
            $replacement->method('getMethod')->willReturn('PATCH');

            $request = $this->createMock(ServerRequestInterface::class);
            $request->method('getMethod')->willReturn('PUT');
            $request->method('getUri')->willReturn($uri);
            $request->expects($enabled ? self::once() : self::never())
                ->method('withMethod')
                ->with('PATCH')
                ->willReturn($replacement);

            $nextUri = $this->createStub(UriInterface::class);
            $nextUri->method('getQuery')->willReturn('unrelated=PATCH');

            $nextRequest = $this->createMock(ServerRequestInterface::class);
            $nextRequest->method('getMethod')->willReturn('PUT');
            $nextRequest->method('getUri')->willReturn($nextUri);
            $nextRequest->expects(self::never())->method('withMethod');

            $response = $this->createStub(ResponseInterface::class);
            $delegated = [];
            $handler = $this->createMock(RequestHandlerInterface::class);
            $handler->expects(self::exactly(2))
                ->method('handle')
                ->willReturnCallback(
                    static function (ServerRequestInterface $effective) use (
                        &$delegated,
                        $response,
                    ): ResponseInterface {
                        $delegated[] = $effective;

                        return $response;
                    },
                );

            self::assertSame($response, $override->process($request, $handler));
            self::assertSame($response, $override->process($nextRequest, $handler));

            self::assertSame([
                $enabled ? $replacement : $request,
                $nextRequest,
            ], $delegated);
            self::assertSame('PUT', $request->getMethod());
            self::assertSame('PUT', $nextRequest->getMethod());

            $runtime = $container->get(KernelRuntimeInterface::class);
            self::assertInstanceOf(HttpParityKernelRuntime::class, $runtime);
            self::assertSame(0, $runtime->begins);
            self::assertSame(0, $runtime->completions);
        }

        self::assertSame($sequences[0], $sequences[1]);
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function middlewarePolicyParticipation(): iterable
    {
        yield 'disabled-unselected' => [false, false];
        yield 'disabled-manually-appended' => [false, true];
        yield 'enabled-tagged' => [true, false];
        yield 'enabled-tagged-and-manual-deduplicated' => [true, true];
    }

    #[DataProvider('middlewarePolicyParticipation')]
    public function testSourceAndCompiledContainersResolveSharedNegotiationPolicyAndParticipation(
        bool $enabled,
        bool $manual,
    ): void {
        $config = self::config();
        $config['http']['negotiation'] = [
            'enabled' => $enabled,
            'supported' => ['html', 'json'],
            'default' => 'html',
            'allow_query_param' => true,
            'query_param_name' => '_representation',
            'strict_accept' => true,
        ];
        $config['http']['method_override']['enabled'] = true;
        $config['http']['context']['enrich']['enabled'] = false;
        $config['http']['tracing']['enabled'] = false;
        $config['http']['metrics']['enabled'] = true;
        $config['http']['access_log']['enabled'] = false;
        $config['http']['request']['json']['enabled'] = true;
        $config['http']['request']['form']['enabled'] = true;

        if ($manual) {
            $config['http']['middleware']['system_pre'] = [ContentNegotiationMiddleware::class];
        }

        [$source, $compiled] = self::containers(self::definitions($config), $config);
        $sequences = [];

        foreach ([$source, $compiled] as $container) {
            $pipeline = $container->get(Pipeline::class);
            $policy = $container->get(ContentNegotiationPolicy::class);
            $negotiation = $container->get(ContentNegotiationMiddleware::class);
            $context = $container->get(ContextStore::class);

            self::assertInstanceOf(Pipeline::class, $pipeline);
            self::assertInstanceOf(ContentNegotiationPolicy::class, $policy);
            self::assertInstanceOf(ContentNegotiationMiddleware::class, $negotiation);
            self::assertInstanceOf(ContextStore::class, $context);

            self::assertSame($policy, $container->get(ContentNegotiationPolicy::class));
            self::assertSame($negotiation, $container->get(ContentNegotiationMiddleware::class));
            self::assertSame($context, $container->get(ContextAccessorInterface::class));
            self::assertSame($context, $container->get(ContextWriterInterface::class));
            self::assertSame($enabled, $policy->enabled());

            foreach (
                [
                    'enabled' => $enabled,
                    'supported' => ['html', 'json'],
                    'default' => 'html',
                    'allowQueryParam' => true,
                    'queryParamName' => '_representation',
                    'strictAccept' => true,
                ] as $property => $expected
            ) {
                self::assertSame(
                    $expected,
                    new \ReflectionProperty(ContentNegotiationPolicy::class, $property)->getValue($policy),
                );
            }

            foreach (
                [
                    'policy' => $policy,
                    'context' => $context,
                    'tracer' => $container->get(TracerPortInterface::class),
                    'meter' => $container->get(MeterPortInterface::class),
                    'logger' => $container->get(LoggerInterface::class),
                    'tracingEnabled' => false,
                    'metricsEnabled' => true,
                    'accessLogEnabled' => false,
                ] as $property => $expected
            ) {
                self::assertSame(
                    $expected,
                    new \ReflectionProperty(ContentNegotiationMiddleware::class, $property)->getValue($negotiation),
                );
            }

            $middleware = new \ReflectionProperty(Pipeline::class, 'middleware')->getValue($pipeline);
            $ids = \array_map(static fn (object $instance): string => $instance::class, $middleware);
            $sequences[] = $ids;

            $overrideIndex = \array_search(MethodOverrideMiddleware::class, $ids, true);
            $negotiationIndex = \array_search(ContentNegotiationMiddleware::class, $ids, true);
            $jsonIndex = \array_search(JsonBodyParserMiddleware::class, $ids, true);
            $formIndex = \array_search(FormBodyParserMiddleware::class, $ids, true);

            self::assertIsInt($overrideIndex);
            self::assertIsInt($jsonIndex);
            self::assertIsInt($formIndex);
            self::assertTrue($overrideIndex < $jsonIndex);
            self::assertTrue($jsonIndex < $formIndex);

            $selected = $enabled || $manual;
            self::assertCount(
                $selected ? 1 : 0,
                \array_keys($ids, ContentNegotiationMiddleware::class, true),
            );

            if ($selected) {
                self::assertIsInt($negotiationIndex);
                self::assertSame($negotiation, $middleware[$negotiationIndex]);

                if ($enabled) {
                    self::assertSame($overrideIndex + 1, $negotiationIndex);
                    self::assertSame($negotiationIndex + 1, $jsonIndex);
                } else {
                    self::assertTrue($formIndex < $negotiationIndex);
                }
            } else {
                self::assertFalse($negotiationIndex);
            }

            foreach (
                [
                    ['_representation=html', 'application/json', 'html'],
                    ['', 'application/json', 'json'],
                ] as [$query, $accept, $format]
            ) {
                self::assertFalse($context->has(ContextKeys::HTTP_RESPONSE_FORMAT));

                $uri = $this->createStub(UriInterface::class);
                $uri->method('getQuery')->willReturn($query);
                $request = $this->createMock(ServerRequestInterface::class);
                $request->expects($enabled ? self::once() : self::never())
                    ->method('getUri')->willReturn($uri);
                $request->expects($enabled && $query === '' ? self::once() : self::never())
                    ->method('hasHeader')->with('Accept')->willReturn(true);
                $request->expects($enabled && $query === '' ? self::once() : self::never())
                    ->method('getHeader')->with('Accept')->willReturn([$accept]);
                $request->expects(self::never())->method('getQueryParams');

                $response = $this->createStub(ResponseInterface::class);
                $handler = $this->createMock(RequestHandlerInterface::class);
                $handler->expects(self::once())
                    ->method('handle')
                    ->with(self::identicalTo($request))
                    ->willReturnCallback(
                        static function (ServerRequestInterface $request) use (
                            $context,
                            $enabled,
                            $format,
                            $response,
                        ): ResponseInterface {
                            self::assertSame($enabled, $context->has(ContextKeys::HTTP_RESPONSE_FORMAT));
                            self::assertSame(
                                $enabled ? $format : null,
                                $context->get(ContextKeys::HTTP_RESPONSE_FORMAT),
                            );

                            return $response;
                        },
                    );

                self::assertSame($response, $negotiation->process($request, $handler));

                $context->reset();
                self::assertFalse($context->has(ContextKeys::HTTP_RESPONSE_FORMAT));
            }

            $runtime = $container->get(KernelRuntimeInterface::class);
            self::assertInstanceOf(HttpParityKernelRuntime::class, $runtime);
            self::assertSame(0, $runtime->begins);
            self::assertSame(0, $runtime->completions);
        }

        self::assertSame($sequences[0], $sequences[1]);
    }

    public function testInvalidSemanticCorsConfigurationFailsDuringPolicyResolutionInBothContainerModes(): void
    {
        $config = self::config();
        $config['http']['cors']['enabled'] = false;
        $config['http']['cors']['allowed_methods'] = ['get'];

        [$source, $compiled] = self::containers(self::definitions($config), $config);

        foreach (
            [
                [$source, 'container-definition-factory-failed'],
                [$compiled, 'container-compiled-factory-failed'],
            ] as [$container, $reason]
        ) {
            try {
                $container->get(CorsPolicy::class);
                self::fail('invalid-cors-policy-must-fail-during-resolution');
            } catch (ContainerException $actual) {
                self::assertSame($reason, $actual->reason());

                if ($container === $source) {
                    $previous = $actual->getPrevious();
                    self::assertInstanceOf(\InvalidArgumentException::class, $previous);
                    self::assertSame('http-cors-allowed-methods-invalid', $previous->getMessage());
                }
            }
        }
    }

    /** @return iterable<string, array{bool, bool, bool}> */
    public static function hardeningDescriptorConfigurations(): iterable
    {
        foreach ([false, true] as $requestIdEnabled) {
            foreach ([false, true] as $securityHeadersEnabled) {
                foreach ([false, true] as $httpsRedirectEnabled) {
                    yield \sprintf(
                        'request-id-%d-security-headers-%d-https-redirect-%d',
                        $requestIdEnabled,
                        $securityHeadersEnabled,
                        $httpsRedirectEnabled,
                    ) => [$requestIdEnabled, $securityHeadersEnabled, $httpsRedirectEnabled];
                }
            }
        }
    }

    /** @return iterable<string, array{bool}> */
    public static function requestIdConfigurations(): iterable
    {
        yield 'request-id-disabled' => [false];
        yield 'request-id-enabled' => [true];
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[DataProvider('factorySelections')]
    public function testAllExplicitFactorySelectionsContributeOnlyTheirSelectedFactoryDescriptors(
        string $selection,
        string $responseClass,
        string $streamClass,
        string $serverRequestClass,
        string $uriClass,
    ): void {
        foreach (HttpRuntimeEntrypointGuard::BUILTIN_FACTORY_CLASSES as $classes) {
            foreach (\array_unique(\array_values($classes)) as $class) {
                if (!\class_exists($class)) {
                    \class_alias(HttpParityExternalFactory::class, $class);
                }
            }
        }

        $config = self::config($selection);
        $definitions = new ContainerDefinitionBuilder();
        new HttpServiceProvider()->define($definitions, new ContainerDefinitionContext($config));
        $operations = $definitions->build()->toDescriptorStream();
        $factoryServices = [];
        $aliases = [];
        $known = [];
        foreach (HttpRuntimeEntrypointGuard::BUILTIN_FACTORY_CLASSES as $classes) {
            foreach ($classes as $class) {
                $known[$class] = true;
            }
        }
        foreach ($operations as $operation) {
            if (($operation['kind'] ?? null) === 'service.class' && isset($known[$operation['id']])) {
                $factoryServices[] = $operation['id'];
            }
            if (($operation['kind'] ?? null) === 'alias'
                && \in_array(
                    $operation['alias'],
                    [
                        ResponseFactoryInterface::class,
                        StreamFactoryInterface::class,
                        ServerRequestFactoryInterface::class,
                        UriFactoryInterface::class,
                    ],
                    true,
                )
            ) {
                $aliases[$operation['alias']] = $operation['serviceId'];
            }
        }

        $expectedFactoryClasses = [
            $responseClass,
            $streamClass,
            $serverRequestClass,
            $uriClass,
        ];
        self::assertSame(\array_values(\array_unique($expectedFactoryClasses)), $factoryServices);
        self::assertSame([
            ResponseFactoryInterface::class => $responseClass,
            StreamFactoryInterface::class => $streamClass,
            ServerRequestFactoryInterface::class => $serverRequestClass,
            UriFactoryInterface::class => $uriClass,
        ], $aliases);
        self::assertTrue(\is_subclass_of($responseClass, ResponseFactoryInterface::class));
        self::assertTrue(\is_subclass_of($streamClass, StreamFactoryInterface::class));
        self::assertTrue(\is_subclass_of($serverRequestClass, ServerRequestFactoryInterface::class));
        self::assertTrue(\is_subclass_of($uriClass, UriFactoryInterface::class));

        $graph = self::compiler()->compile(self::definitions($config))->toArray();
        self::assertSame($responseClass, $graph['aliases'][ResponseFactoryInterface::class]);
        self::assertSame($streamClass, $graph['aliases'][StreamFactoryInterface::class]);
        self::assertSame($serverRequestClass, $graph['aliases'][ServerRequestFactoryInterface::class]);
        self::assertSame($uriClass, $graph['aliases'][UriFactoryInterface::class]);

        [$source, $compiled] = self::containers(self::definitions($config), $config);
        foreach ([$source, $compiled] as $container) {
            $factories = [
                ResponseFactoryInterface::class => $container->get(ResponseFactoryInterface::class),
                StreamFactoryInterface::class => $container->get(StreamFactoryInterface::class),
                ServerRequestFactoryInterface::class => $container->get(ServerRequestFactoryInterface::class),
                UriFactoryInterface::class => $container->get(UriFactoryInterface::class),
            ];
            self::assertInstanceOf(ResponseFactoryInterface::class, $factories[ResponseFactoryInterface::class]);
            self::assertInstanceOf(StreamFactoryInterface::class, $factories[StreamFactoryInterface::class]);
            self::assertInstanceOf(
                ServerRequestFactoryInterface::class,
                $factories[ServerRequestFactoryInterface::class],
            );
            self::assertInstanceOf(UriFactoryInterface::class, $factories[UriFactoryInterface::class]);

            $classesByContract = [
                ResponseFactoryInterface::class => $responseClass,
                StreamFactoryInterface::class => $streamClass,
                ServerRequestFactoryInterface::class => $serverRequestClass,
                UriFactoryInterface::class => $uriClass,
            ];
            $contracts = \array_keys($classesByContract);
            foreach ($contracts as $index => $contract) {
                foreach (\array_slice($contracts, $index + 1) as $otherContract) {
                    if ($classesByContract[$contract] === $classesByContract[$otherContract]) {
                        self::assertSame($factories[$contract], $factories[$otherContract]);
                    } else {
                        self::assertNotSame($factories[$contract], $factories[$otherContract]);
                    }
                }
            }
        }
    }

    /** @return iterable<string, array{string, string, string, string, string}> */
    public static function factorySelections(): iterable
    {
        yield 'nyholm-shared' => [
            'nyholm',
            'Nyholm\\Psr7\\Factory\\Psr17Factory',
            'Nyholm\\Psr7\\Factory\\Psr17Factory',
            'Nyholm\\Psr7\\Factory\\Psr17Factory',
            'Nyholm\\Psr7\\Factory\\Psr17Factory',
        ];
        yield 'guzzlehttp-shared' => [
            'guzzlehttp',
            'GuzzleHttp\\Psr7\\HttpFactory',
            'GuzzleHttp\\Psr7\\HttpFactory',
            'GuzzleHttp\\Psr7\\HttpFactory',
            'GuzzleHttp\\Psr7\\HttpFactory',
        ];
        yield 'laminas-distinct' => [
            'laminas',
            'Laminas\\Diactoros\\ResponseFactory',
            'Laminas\\Diactoros\\StreamFactory',
            'Laminas\\Diactoros\\ServerRequestFactory',
            'Laminas\\Diactoros\\UriFactory',
        ];
        yield 'slim-distinct' => [
            'slim',
            'Slim\\Psr7\\Factory\\ResponseFactory',
            'Slim\\Psr7\\Factory\\StreamFactory',
            'Slim\\Psr7\\Factory\\ServerRequestFactory',
            'Slim\\Psr7\\Factory\\UriFactory',
        ];
    }

    public function testSourceAndCompiledPipelinePoliciesFollowEffectiveModulePlan(): void
    {
        foreach ([false, true] as $enabled) {
            $config = self::config();
            $plan = $enabled ? self::httpAppPlan() : self::plan();
            if ($enabled) {
                $config['errors'] = require __DIR__ . '/../../../errors/config/errors.php';
                $config['problem_details'] = require __DIR__ . '/../../../problem-details/config/problem_details.php';
                $config['http_app'] = require __DIR__ . '/../../../http-app/config/http_app.php';
            }
            $set = self::definitions($config, httpApp: $enabled);
            [$source, $compiled] = self::containers($set, $config, plan: $plan);
            $expectedPolicies = [
                'guardedContinuation' => $enabled,
                'protectedRequestAttributes' => $enabled ? ['coretsia.http_app.route_dispatch'] : [],
                'protectRoutingInputs' => $enabled,
            ];
            $sequences = [];
            foreach ([$source, $compiled] as $container) {
                self::assertSame($plan, $container->get(ModulePlan::class));
                $pipeline = $container->get(Pipeline::class);
                self::assertInstanceOf(Pipeline::class, $pipeline);
                self::assertSame($pipeline, $container->get(Pipeline::class));
                foreach ($expectedPolicies as $name => $value) {
                    $property = new \ReflectionProperty(Pipeline::class, $name);
                    self::assertTrue($property->isReadOnly());
                    self::assertSame($value, $property->getValue($pipeline));
                }
                $terminal = new \ReflectionProperty(Pipeline::class, 'terminal')->getValue($pipeline);
                self::assertSame($container->get(RequestHandlerInterface::class), $terminal);
                $middleware = new \ReflectionProperty(Pipeline::class, 'middleware')->getValue($pipeline);
                $ids = \array_map(static fn (object $instance): string => $instance::class, $middleware);
                $sequences[] = $ids;

                foreach (
                    [
                        ErrorDescriptorToProblemDetailsAdapter::class,
                        ProblemDetailsJsonRenderer::class,
                        ProblemDetailsHtmlRenderer::class,
                        ProblemDetailsRendererSelector::class,
                        HttpErrorHandlingMiddleware::class,
                    ] as $id
                ) {
                    self::assertSame(
                        $enabled,
                        \in_array($id, $container->serviceIds(), true),
                    );
                }

                if ($enabled) {
                    self::assertSame(HttpErrorHandlingMiddleware::class, $ids[0]);
                    $errorMiddleware = $container->get(HttpErrorHandlingMiddleware::class);
                    $selector = $container->get(ProblemDetailsRendererSelector::class);

                    self::assertSame($errorMiddleware, $middleware[0]);
                    self::assertInstanceOf(ProblemDetailsRendererSelector::class, $selector);
                    self::assertTrue($selector->canVaryByAccept());

                    foreach (
                        [
                            'adapter' => ErrorDescriptorToProblemDetailsAdapter::class,
                            'jsonRenderer' => ProblemDetailsJsonRenderer::class,
                            'htmlRenderer' => ProblemDetailsHtmlRenderer::class,
                            'selector' => ProblemDetailsRendererSelector::class,
                            'meter' => MeterPortInterface::class,
                        ] as $property => $serviceId
                    ) {
                        self::assertSame(
                            $container->get($serviceId),
                            new \ReflectionProperty(HttpErrorHandlingMiddleware::class, $property)
                                ->getValue($errorMiddleware),
                        );
                    }

                    self::assertSame(
                        $container->get(ContextAccessorInterface::class),
                        new \ReflectionProperty(ProblemDetailsRendererSelector::class, 'context')
                            ->getValue($selector),
                    );
                    self::assertFalse(
                        new \ReflectionProperty(HttpErrorHandlingMiddleware::class, 'metricsEnabled')
                            ->getValue($errorMiddleware),
                    );

                    self::assertContains(RouterMiddleware::class, $ids);
                    self::assertSame(ActionDispatchMiddleware::class, $ids[\count($ids) - 1]);
                } else {
                    self::assertNotContains(RouterMiddleware::class, $ids);
                    self::assertNotContains(ActionDispatchMiddleware::class, $ids);
                    self::assertNotContains(HttpErrorHandlingMiddleware::class, $ids);
                }
            }
            self::assertSame($sequences[0], $sequences[1]);
        }
    }

    public function testSystemEndpointFixturePreservesProblemDetailsDefaultsOverridesAndModuleIsolation(): void
    {
        $defaults = require __DIR__ . '/../../../problem-details/config/problem_details.php';

        $overrides = [
            'renderers' => [
                'enabled' => [
                    'html' => false,
                ],
            ],
            'metrics' => [
                'enabled' => true,
            ],
        ];

        $expectedOverrides = [
            'metrics' => [
                'enabled' => true,
            ],
            'renderers' => [
                'enabled' => [
                    'html' => false,
                    'json' => true,
                ],
            ],
        ];

        foreach (
            [
                [
                    ['problemDetails' => true],
                    $defaults,
                ],
                [
                    [
                        'problemDetails' => true,
                        'problem_details' => $overrides,
                    ],
                    $expectedOverrides,
                ],
                [
                    ['problem_details' => $overrides],
                    null,
                ],
            ] as [$options, $expectedConfig]
        ) {
            foreach (['source', 'compiled'] as $mode) {
                $fixture = SystemEndpointRuntimeFixture::boot(
                    $mode,
                    fn (string $class): object => $this->createStub($class),
                    $options,
                );

                try {
                    $container = $fixture->container;
                    $repository = $container->get(ConfigRepositoryInterface::class);
                    $selected = $expectedConfig !== null;

                    self::assertSame($selected, $repository->has('problem_details'));
                    self::assertSame($expectedConfig, $repository->get('problem_details'));
                    self::assertSame(
                        $selected,
                        $container->get(ModulePlan::class)->hasEnabledModule('platform.problem-details'),
                    );

                    foreach (
                        [
                            ErrorDescriptorToProblemDetailsAdapter::class,
                            ProblemDetailsJsonRenderer::class,
                            ProblemDetailsHtmlRenderer::class,
                            ProblemDetailsRendererSelector::class,
                            HttpErrorHandlingMiddleware::class,
                        ] as $id
                    ) {
                        self::assertSame(
                            $selected,
                            \in_array($id, $container->serviceIds(), true),
                        );
                    }

                    if (!$selected) {
                        continue;
                    }

                    $selector = $container->get(ProblemDetailsRendererSelector::class);
                    $middleware = $container->get(HttpErrorHandlingMiddleware::class);

                    self::assertSame(
                        $expectedConfig['renderers']['enabled']['json']
                        && $expectedConfig['renderers']['enabled']['html'],
                        $selector->canVaryByAccept(),
                    );
                    self::assertSame(
                        $expectedConfig['metrics']['enabled'],
                        new \ReflectionProperty(HttpErrorHandlingMiddleware::class, 'metricsEnabled')
                            ->getValue($middleware),
                    );
                } finally {
                    $fixture->close();
                }
            }
        }
    }

    public function testCanonicalHttpServicesCannotRetainMutableRequestLifecycleState(): void
    {
        $expectedProperties = [
            HttpKernel::class => [
                'runtime',
                'stopwatch',
                'pipeline',
                'finalizer',
                'metrics',
                'accessLog',
                'spans',
                'requestIds',
                'corsPolicy',
            ],
            HttpResponseFinalizer::class => [
                'correlationIds',
                'enabled',
                'headerName',
                'requestIds',
                'securityHeaders',
            ],
            SecurityHeadersPolicy::class => ['headers'],
            HttpsRedirectPolicy::class => [
                'allowedMethods',
                'enabled',
                'status',
                'targetAuthority',
            ],
            MethodOverridePolicy::class => [
                'allowedMethods',
                'enabled',
                'allowFromHeaders',
                'allowFromQuery',
                'onlyIfOriginalPost',
                'paramName',
                'headerName',
            ],
            MethodOverrideMiddleware::class => [
                'policy',
                'corsPolicy',
                'httpsRedirectPolicy',
                'tracer',
                'meter',
                'logger',
                'proxyEnabled',
                'tracingEnabled',
                'metricsEnabled',
                'accessLogEnabled',
            ],
            ContentNegotiationPolicy::class => [
                'supported',
                'enabled',
                'default',
                'allowQueryParam',
                'queryParamName',
                'strictAccept',
            ],
            ContentNegotiationMiddleware::class => [
                'policy',
                'context',
                'tracer',
                'meter',
                'logger',
                'tracingEnabled',
                'metricsEnabled',
                'accessLogEnabled',
            ],
            HttpsRedirectMiddleware::class => [
                'policy',
                'responses',
                'meter',
                'logger',
                'proxyEnabled',
                'metricsEnabled',
                'accessLogEnabled',
            ],
            MaintenanceStateStore::class => ['paths', 'locks'],
            MaintenanceMiddleware::class => [
                'state',
                'responses',
                'streams',
                'meter',
                'logger',
                'enabled',
                'retryAfterDefaultSeconds',
                'metricsEnabled',
                'accessLogEnabled',
            ],
            MaintenanceEnableCommand::class => ['stateStore'],
            MaintenanceDisableCommand::class => ['stateStore'],
            MaintenanceStatusCommand::class => ['stateStore'],
            RequestIdPolicy::class => [
                'context',
                'contextAccessor',
                'generator',
                'enabled',
                'headerName',
                'acceptFromUpstream',
                'maxLength',
            ],
            HttpRequestMetricsRecorder::class => ['meter', 'enabled'],
            HttpAccessLogWriter::class => ['logger', 'enabled'],
            HttpRequestSpanRecorder::class => ['tracer', 'enabled'],
            Pipeline::class => [
                'middleware',
                'protectedRequestAttributes',
                'terminal',
                'guardedContinuation',
                'protectRoutingInputs',
            ],
            FallbackResponses::class => ['responses', 'streams'],
            FallbackRouter::class => [
                'responses',
                'clock',
                'meter',
                'metricsEnabled',
                'debug',
            ],
            FallbackRouterHandler::class => ['router', 'responses'],
            DebugGuard::class => [
                'allowedIps',
                'allowedOperations',
                'configPrefixes',
                'runtime',
                'modulePlan',
                'trustedProxy',
                'proxyEnabled',
                'enabled',
                'tokenSha256',
            ],
            DebugRouter::class => [
                'guard',
                'headers',
                'modules',
                'config',
                'cache',
                'meter',
                'logger',
                'metricsEnabled',
                'accessLogEnabled',
            ],
            DebugHeadersHandler::class => ['redactor', 'responses'],
            DebugModuleListHandler::class => ['modulePlan', 'responses'],
            DebugConfigHandler::class => [
                'config',
                'guard',
                'redactor',
                'keyClassifier',
                'responses',
            ],
            DebugCacheHandler::class => ['runtime', 'responses'],
            TrustedProxyPolicy::class => ['trustedNetworks'],
        ];

        foreach ($expectedProperties as $class => $names) {
            $reflection = new \ReflectionClass($class);
            self::assertTrue($reflection->isReadOnly());
            $properties = $reflection->getProperties();
            self::assertSame(
                $names,
                \array_map(
                    static fn (\ReflectionProperty $property): string => $property->getName(),
                    $properties,
                ),
            );
            foreach ($properties as $property) {
                self::assertFalse($property->isStatic());
            }
        }

        $corsPolicyProperty = new \ReflectionProperty(HttpKernel::class, 'corsPolicy');
        self::assertSame(CorsPolicy::class, (string) $corsPolicyProperty->getType());
        self::assertTrue($corsPolicyProperty->isReadOnly());

        foreach ([HttpKernel::class, HttpResponseFinalizer::class] as $class) {
            $propertyTypes = \array_map(
                static fn (\ReflectionProperty $property): string => (string) $property->getType(),
                new \ReflectionClass($class)->getProperties(),
            );
            self::assertNotContains(CorsRequestState::class, $propertyTypes);
        }
    }

    public function testRequestIdPolicyIsAMandatoryConstructorDependencyOfBothHttpOwners(): void
    {
        foreach ([HttpKernel::class, HttpResponseFinalizer::class] as $class) {
            $reflection = new \ReflectionClass($class);
            $constructor = $reflection->getConstructor();

            self::assertNotNull($constructor);
            $parameters = [];
            foreach ($constructor->getParameters() as $candidate) {
                $parameters[$candidate->getName()] = $candidate;
            }

            self::assertArrayHasKey('requestIds', $parameters);
            $parameter = $parameters['requestIds'];
            $type = $parameter->getType();
            self::assertInstanceOf(\ReflectionNamedType::class, $type);
            self::assertSame(RequestIdPolicy::class, $type->getName());
            self::assertFalse($type->allowsNull());
            self::assertFalse($parameter->isOptional());
            self::assertFalse($parameter->isDefaultValueAvailable());
        }
    }

    public function testCorsPolicyIsAMandatoryConstructorDependencyOfHttpKernel(): void
    {
        $constructor = new \ReflectionClass(HttpKernel::class)->getConstructor();
        self::assertNotNull($constructor);

        $parameters = [];
        foreach ($constructor->getParameters() as $parameter) {
            $parameters[$parameter->getName()] = $parameter;
        }

        self::assertArrayHasKey('corsPolicy', $parameters);

        $parameter = $parameters['corsPolicy'];
        $type = $parameter->getType();

        self::assertInstanceOf(\ReflectionNamedType::class, $type);
        self::assertSame(CorsPolicy::class, $type->getName());
        self::assertFalse($type->allowsNull());
        self::assertFalse($parameter->isOptional());
        self::assertFalse($parameter->isDefaultValueAvailable());
    }

    public function testSecurityHeadersPolicyIsAMandatoryConstructorDependencyOfTheFinalizer(): void
    {
        $constructor = new \ReflectionClass(HttpResponseFinalizer::class)->getConstructor();
        self::assertNotNull($constructor);

        $parameters = [];
        foreach ($constructor->getParameters() as $parameter) {
            $parameters[$parameter->getName()] = $parameter;
        }

        self::assertArrayHasKey('securityHeaders', $parameters);

        $parameter = $parameters['securityHeaders'];
        $type = $parameter->getType();

        self::assertInstanceOf(\ReflectionNamedType::class, $type);
        self::assertSame(SecurityHeadersPolicy::class, $type->getName());
        self::assertFalse($type->allowsNull());
        self::assertFalse($parameter->isOptional());
        self::assertFalse($parameter->isDefaultValueAvailable());

        self::assertSame(
            $parameters['requestIds']->getPosition() + 1,
            $parameter->getPosition(),
        );
    }

    public function testHardeningServicesHaveOnlyMandatoryConstructorDependencies(): void
    {
        foreach (
            [
                SecurityHeadersPolicy::class,
                HttpsRedirectPolicy::class,
                HttpsRedirectMiddleware::class,
                CorsPolicy::class,
                CorsMiddleware::class,
                MethodOverridePolicy::class,
                MethodOverrideMiddleware::class,
                ContentNegotiationPolicy::class,
                ContentNegotiationMiddleware::class,
                FormBodyParserMiddleware::class,
            ] as $class
        ) {
            $reflection = new \ReflectionClass($class);
            self::assertTrue($reflection->isFinal());
            self::assertTrue($reflection->isReadOnly());

            $constructor = $reflection->getConstructor();
            self::assertNotNull($constructor);

            foreach ($constructor->getParameters() as $parameter) {
                self::assertFalse($parameter->allowsNull());
                self::assertFalse($parameter->isOptional());
                self::assertFalse($parameter->isDefaultValueAvailable());
            }
        }
    }

    public function testMethodOverrideAndNegotiationServicesHaveExactReadonlyConstructorContracts(): void
    {
        $expected = [
            MethodOverridePolicy::class => [
                'enabled' => 'bool',
                'allowFromHeaders' => 'bool',
                'allowFromQuery' => 'bool',
                'onlyIfOriginalPost' => 'bool',
                'allowedMethods' => 'array',
                'paramName' => 'string',
                'headerName' => 'string',
            ],
            MethodOverrideMiddleware::class => [
                'policy' => MethodOverridePolicy::class,
                'corsPolicy' => CorsPolicy::class,
                'httpsRedirectPolicy' => HttpsRedirectPolicy::class,
                'tracer' => TracerPortInterface::class,
                'meter' => MeterPortInterface::class,
                'logger' => LoggerInterface::class,
                'proxyEnabled' => 'bool',
                'tracingEnabled' => 'bool',
                'metricsEnabled' => 'bool',
                'accessLogEnabled' => 'bool',
            ],
            ContentNegotiationPolicy::class => [
                'enabled' => 'bool',
                'supported' => 'array',
                'default' => 'string',
                'allowQueryParam' => 'bool',
                'queryParamName' => 'string',
                'strictAccept' => 'bool',
            ],
            ContentNegotiationMiddleware::class => [
                'policy' => ContentNegotiationPolicy::class,
                'context' => ContextWriterInterface::class,
                'tracer' => TracerPortInterface::class,
                'meter' => MeterPortInterface::class,
                'logger' => LoggerInterface::class,
                'tracingEnabled' => 'bool',
                'metricsEnabled' => 'bool',
                'accessLogEnabled' => 'bool',
            ],
        ];

        foreach ($expected as $class => $types) {
            $reflection = new \ReflectionClass($class);
            $constructor = $reflection->getConstructor();

            self::assertTrue($reflection->isFinal());
            self::assertTrue($reflection->isReadOnly());
            self::assertNotNull($constructor);

            $parameters = $constructor->getParameters();
            self::assertSame(
                \array_keys($types),
                \array_map(
                    static fn (\ReflectionParameter $parameter): string => $parameter->getName(),
                    $parameters,
                ),
            );

            foreach ($parameters as $parameter) {
                $name = $parameter->getName();
                $type = $parameter->getType();
                $property = $reflection->getProperty($name);

                self::assertInstanceOf(\ReflectionNamedType::class, $type);
                self::assertSame($types[$name], $type->getName());
                self::assertFalse($type->allowsNull());
                self::assertFalse($parameter->isOptional());
                self::assertFalse($parameter->isDefaultValueAvailable());
                self::assertSame($types[$name], (string) $property->getType());
                self::assertTrue($property->isReadOnly());
                self::assertFalse($property->isStatic());
            }
        }
    }

    public function testTerminalServicesHaveOnlyMandatoryConstructorDependencies(): void
    {
        $expectedTypes = [
            FallbackResponses::class => [
                ResponseFactoryInterface::class,
                StreamFactoryInterface::class,
            ],
            FallbackRouter::class => [
                FallbackResponses::class,
                ClockInterface::class,
                MeterPortInterface::class,
                'bool',
                DebugRouter::class,
            ],
            FallbackRouterHandler::class => [
                FallbackRouter::class,
                FallbackResponses::class,
            ],
            DebugGuard::class => [
                RuntimeDiagnosticsInput::class,
                ModulePlan::class,
                TrustedProxyPolicy::class,
                'bool',
                'bool',
                'array',
                'string',
                'array',
                'array',
            ],
            DebugRouter::class => [
                DebugGuard::class,
                DebugHeadersHandler::class,
                DebugModuleListHandler::class,
                DebugConfigHandler::class,
                DebugCacheHandler::class,
                MeterPortInterface::class,
                LoggerInterface::class,
                'bool',
                'bool',
            ],
            DebugHeadersHandler::class => [
                SensitiveDataRedactorInterface::class,
                FallbackResponses::class,
            ],
            DebugModuleListHandler::class => [
                ModulePlan::class,
                FallbackResponses::class,
            ],
            DebugConfigHandler::class => [
                ConfigRepositoryInterface::class,
                DebugGuard::class,
                SensitiveDataRedactorInterface::class,
                SensitiveKeyClassifierInterface::class,
                FallbackResponses::class,
            ],
            DebugCacheHandler::class => [
                RuntimeDiagnosticsInput::class,
                FallbackResponses::class,
            ],
        ];

        foreach ($expectedTypes as $class => $types) {
            $reflection = new \ReflectionClass($class);

            self::assertTrue($reflection->isFinal());
            self::assertTrue($reflection->isReadOnly());

            $constructor = $reflection->getConstructor();
            self::assertNotNull($constructor);

            $parameters = $constructor->getParameters();
            self::assertCount(\count($types), $parameters);

            foreach ($parameters as $index => $parameter) {
                self::assertSame(
                    $types[$index],
                    (string) $parameter->getType(),
                );
                self::assertFalse($parameter->allowsNull());
                self::assertFalse($parameter->isOptional());
                self::assertFalse($parameter->isDefaultValueAvailable());
            }
        }
    }

    public function testMaintenanceServicesHaveOnlyMandatoryConstructorDependencies(): void
    {
        foreach (
            [
                MaintenanceMessage::class,
                MaintenanceStateStore::class,
                MaintenanceMiddleware::class,
                ...self::MAINTENANCE_COMMANDS,
            ] as $class
        ) {
            $reflection = new \ReflectionClass($class);

            self::assertTrue($reflection->isFinal());
            self::assertTrue($reflection->isReadOnly());

            $constructor = $reflection->getConstructor();
            self::assertNotNull($constructor);

            foreach ($constructor->getParameters() as $parameter) {
                self::assertFalse($parameter->isOptional());
                self::assertFalse($parameter->isDefaultValueAvailable());

                self::assertSame(
                    $class === MaintenanceMessage::class
                    && $parameter->getName() === 'retryAfterSeconds',
                    $parameter->allowsNull(),
                );
            }
        }
    }

    public function testHardeningPoliciesResolveCanonicalValuesFromRuntimeConfiguration(): void
    {
        $config = self::config();
        $authority = '[2001:db8::1]:8443';
        $csp = 'default-src ' . \str_repeat('https://example.test ', 64) . 'https://other.example';

        $config['http']['security_headers']['enabled'] = true;
        $config['http']['security_headers']['csp'] = $csp;
        $config['http']['https_redirect']['enabled'] = true;
        $config['http']['https_redirect']['target_authority'] = $authority;

        [$source, $compiled] = self::containers(self::definitions($config), $config);

        foreach ([$source, $compiled] as $container) {
            $securityHeaders = $container->get(SecurityHeadersPolicy::class);
            $httpsRedirect = $container->get(HttpsRedirectPolicy::class);

            self::assertInstanceOf(SecurityHeadersPolicy::class, $securityHeaders);
            self::assertInstanceOf(HttpsRedirectPolicy::class, $httpsRedirect);

            self::assertTrue(
                ($securityHeaders->headers()['Content-Security-Policy'] ?? null) === $csp,
                'security-header-policy-value-mismatch',
            );
            self::assertTrue(
                $httpsRedirect->targetAuthority() === $authority,
                'https-redirect-target-authority-mismatch',
            );
        }
    }

    public function testEnabledInvalidRedirectPolicyFailsDuringMiddlewareResolutionBeforeUnitOfWork(): void
    {
        $config = self::config();
        $config['http']['https_redirect']['enabled'] = true;
        $config['http']['https_redirect']['target_authority'] = 'https://example.test';

        [$source, $compiled] = self::containers(self::definitions($config), $config);

        foreach (
            [
                [$source, 'container-definition-factory-failed'],
                [$compiled, 'container-compiled-factory-failed'],
            ] as [$container, $reason]
        ) {
            $runtime = $container->get(KernelRuntimeInterface::class);
            self::assertInstanceOf(HttpParityKernelRuntime::class, $runtime);
            self::assertSame(0, $runtime->begins);
            self::assertSame(0, $runtime->completions);

            try {
                $container->get(Pipeline::class);
                self::fail('invalid-enabled-redirect-policy-must-fail-during-resolution');
            } catch (ContainerException $actual) {
                self::assertSame($reason, $actual->reason());

                if ($container === $source) {
                    $previous = $actual->getPrevious();
                    self::assertInstanceOf(\InvalidArgumentException::class, $previous);
                    self::assertSame('http-https-redirect-target-authority-invalid', $previous->getMessage());
                }
            }

            self::assertSame(0, $runtime->begins);
            self::assertSame(0, $runtime->completions);
        }
    }

    public function testDisabledInvalidRedirectPolicyDoesNotRequireEagerResolution(): void
    {
        $config = self::config();
        $config['http']['https_redirect']['enabled'] = false;
        $config['http']['https_redirect']['target_authority'] = 'https://example.test';
        $config['http']['method_override']['enabled'] = false;

        [$source, $compiled] = self::containers(self::definitions($config), $config);

        foreach (
            [
                [$source, 'container-definition-factory-failed'],
                [$compiled, 'container-compiled-factory-failed'],
            ] as [$container, $reason]
        ) {
            $runtime = $container->get(KernelRuntimeInterface::class);
            self::assertInstanceOf(HttpParityKernelRuntime::class, $runtime);

            $pipeline = $container->get(Pipeline::class);
            self::assertInstanceOf(Pipeline::class, $pipeline);
            self::assertInstanceOf(HttpKernel::class, $container->get(HttpKernelInterface::class));

            $resolvedMiddleware = new \ReflectionProperty(Pipeline::class, 'middleware')->getValue($pipeline);
            self::assertIsArray($resolvedMiddleware);

            foreach ($resolvedMiddleware as $middleware) {
                self::assertNotInstanceOf(HttpsRedirectMiddleware::class, $middleware);
                self::assertNotInstanceOf(MethodOverrideMiddleware::class, $middleware);
            }

            self::assertSame(0, $runtime->begins);
            self::assertSame(0, $runtime->completions);

            try {
                $container->get(HttpsRedirectPolicy::class);
                self::fail('invalid-redirect-policy-must-fail-when-explicitly-resolved');
            } catch (ContainerException $actual) {
                self::assertSame($reason, $actual->reason());
            }

            self::assertSame(0, $runtime->begins);
            self::assertSame(0, $runtime->completions);
        }
    }

    #[DataProvider('middlewarePolicyParticipation')]
    public function testInvalidMethodOverridePolicyResolutionFollowsMiddlewareParticipation(
        bool $enabled,
        bool $manual,
    ): void {
        $config = self::config();
        $config['http']['method_override']['enabled'] = $enabled;
        $config['http']['method_override']['allowed_methods'] = ['PUT', 'PUT'];

        if ($manual) {
            $config['http']['middleware']['system_pre'] = [MethodOverrideMiddleware::class];
        }

        [$source, $compiled] = self::containers(self::definitions($config), $config);

        foreach (
            [
                [$source, 'container-definition-factory-failed'],
                [$compiled, 'container-compiled-factory-failed'],
            ] as [$container, $reason]
        ) {
            $runtime = $container->get(KernelRuntimeInterface::class);
            self::assertInstanceOf(HttpParityKernelRuntime::class, $runtime);
            self::assertSame(0, $runtime->begins);
            self::assertSame(0, $runtime->completions);

            if ($enabled || $manual) {
                self::assertPolicyResolutionFails(
                    $container,
                    Pipeline::class,
                    $reason,
                    'http-method-override-allowed-methods-invalid',
                );
            } else {
                $pipeline = $container->get(Pipeline::class);
                self::assertInstanceOf(Pipeline::class, $pipeline);
                self::assertInstanceOf(HttpKernel::class, $container->get(HttpKernelInterface::class));

                $middleware = new \ReflectionProperty(Pipeline::class, 'middleware')->getValue($pipeline);
                foreach ($middleware as $instance) {
                    self::assertNotInstanceOf(MethodOverrideMiddleware::class, $instance);
                }
            }

            self::assertPolicyResolutionFails(
                $container,
                MethodOverridePolicy::class,
                $reason,
                'http-method-override-allowed-methods-invalid',
            );

            self::assertSame(0, $runtime->begins);
            self::assertSame(0, $runtime->completions);
        }
    }

    #[DataProvider('middlewarePolicyParticipation')]
    public function testInvalidNegotiationPolicyResolutionFollowsMiddlewareParticipation(
        bool $enabled,
        bool $manual,
    ): void {
        $config = self::config();
        $config['http']['negotiation']['enabled'] = $enabled;
        $config['http']['negotiation']['supported'] = ['json', 'json'];

        if ($manual) {
            $config['http']['middleware']['system_pre'] = [ContentNegotiationMiddleware::class];
        }

        [$source, $compiled] = self::containers(self::definitions($config), $config);

        foreach (
            [
                [$source, 'container-definition-factory-failed'],
                [$compiled, 'container-compiled-factory-failed'],
            ] as [$container, $reason]
        ) {
            $runtime = $container->get(KernelRuntimeInterface::class);
            self::assertInstanceOf(HttpParityKernelRuntime::class, $runtime);
            self::assertSame(0, $runtime->begins);
            self::assertSame(0, $runtime->completions);

            if ($enabled || $manual) {
                self::assertPolicyResolutionFails(
                    $container,
                    Pipeline::class,
                    $reason,
                    'http-negotiation-supported-invalid',
                );
            } else {
                $pipeline = $container->get(Pipeline::class);
                self::assertInstanceOf(Pipeline::class, $pipeline);
                self::assertInstanceOf(HttpKernel::class, $container->get(HttpKernelInterface::class));

                $middleware = new \ReflectionProperty(Pipeline::class, 'middleware')->getValue($pipeline);
                foreach ($middleware as $instance) {
                    self::assertNotInstanceOf(ContentNegotiationMiddleware::class, $instance);
                }
            }

            self::assertPolicyResolutionFails(
                $container,
                ContentNegotiationPolicy::class,
                $reason,
                'http-negotiation-supported-invalid',
            );

            self::assertSame(0, $runtime->begins);
            self::assertSame(0, $runtime->completions);
        }
    }

    public function testSelectedMethodOverrideRequiresValidDisabledRedirectPolicyBeforeUnitOfWork(): void
    {
        foreach ([[true, false], [false, true]] as [$enabled, $manual]) {
            $config = self::config();
            $config['http']['https_redirect']['enabled'] = false;
            $config['http']['https_redirect']['target_authority'] = 'https://example.test';
            $config['http']['method_override']['enabled'] = $enabled;

            if ($manual) {
                $config['http']['middleware']['system_pre'] = [MethodOverrideMiddleware::class];
            }

            [$source, $compiled] = self::containers(self::definitions($config), $config);

            foreach (
                [
                    [$source, 'container-definition-factory-failed'],
                    [$compiled, 'container-compiled-factory-failed'],
                ] as [$container, $reason]
            ) {
                $runtime = $container->get(KernelRuntimeInterface::class);
                self::assertInstanceOf(HttpParityKernelRuntime::class, $runtime);
                self::assertSame(0, $runtime->begins);
                self::assertSame(0, $runtime->completions);

                $policy = $container->get(MethodOverridePolicy::class);
                self::assertInstanceOf(MethodOverridePolicy::class, $policy);
                self::assertSame($enabled, $policy->enabled());

                self::assertPolicyResolutionFails(
                    $container,
                    Pipeline::class,
                    $reason,
                    'http-https-redirect-target-authority-invalid',
                );

                self::assertSame(0, $runtime->begins);
                self::assertSame(0, $runtime->completions);
            }
        }
    }

    #[DataProvider('maintenanceConfigurations')]
    public function testSourceAndCompiledContainersObserveIsolatedMaintenanceStateWithoutRebuilding(
        bool $maintenanceEnabled,
    ): void {
        $config = self::config();

        $config['http']['maintenance'] = [
            'enabled' => $maintenanceEnabled,
            'retry_after_default_seconds' => 75,
        ];
        $config['http']['correlation']['enabled'] = false;
        $config['http']['tracing']['enabled'] = false;
        $config['http']['metrics']['enabled'] = false;
        $config['http']['access_log']['enabled'] = false;
        $config['http']['context']['enrich']['enabled'] = false;
        $config['http']['request']['json']['enabled'] = false;

        $set = self::definitions($config);
        $descriptors = $set->toDescriptorStream();
        $graph = self::compiler()->compile($set)->toArray();
        $encodedGraph = \serialize($graph);

        self::assertFalse(
            \str_contains($encodedGraph, 'var/maintenance'),
            'maintenance-state-path-in-compiled-graph',
        );
        self::assertFalse(
            \str_contains($encodedGraph, 'maintenance.lock'),
            'maintenance-lock-path-in-compiled-graph',
        );
        self::assertFalse(
            \str_contains($encodedGraph, 'message.json'),
            'maintenance-message-path-in-compiled-graph',
        );

        $temporaryDirectory = \realpath(\sys_get_temp_dir());
        self::assertIsString($temporaryDirectory);

        $roots = [];
        $fixtures = [];

        try {
            foreach ([0, 1] as $index) {
                $root = \rtrim($temporaryDirectory, '/\\')
                    . '/coretsia-http-maintenance-parity-'
                    . \bin2hex(\random_bytes(8));

                self::assertTrue(
                    @\mkdir($root, 0700),
                    'maintenance-test-root-creation-failed',
                );

                $roots[] = $root;
                $paths = new RuntimePathContext($root, $root . '/var/cache');

                foreach (self::containers($set, $config, $paths) as $container) {
                    $store = $container->get(MaintenanceStateStore::class);
                    $middleware = $container->get(MaintenanceMiddleware::class);
                    $kernel = $container->get(HttpKernelInterface::class);
                    $pipeline = $container->get(Pipeline::class);
                    $locks = $container->get(ScopedFileLock::class);
                    $stack = $container->get(HttpMiddlewareStackBuilder::class);

                    self::assertInstanceOf(MaintenanceStateStore::class, $store);
                    self::assertInstanceOf(MaintenanceMiddleware::class, $middleware);
                    self::assertInstanceOf(HttpKernel::class, $kernel);
                    self::assertInstanceOf(Pipeline::class, $pipeline);
                    self::assertInstanceOf(ScopedFileLock::class, $locks);
                    self::assertInstanceOf(HttpMiddlewareStackBuilder::class, $stack);

                    self::assertSame($paths, $container->get(RuntimePathContext::class));
                    self::assertSame(
                        $paths,
                        new \ReflectionProperty(MaintenanceStateStore::class, 'paths')->getValue($store),
                    );
                    self::assertSame(
                        $locks,
                        new \ReflectionProperty(MaintenanceStateStore::class, 'locks')->getValue($store),
                    );
                    self::assertSame(
                        $store,
                        new \ReflectionProperty(MaintenanceMiddleware::class, 'state')->getValue($middleware),
                    );

                    self::assertSame($store, $container->get(MaintenanceStateStore::class));
                    self::assertSame($middleware, $container->get(MaintenanceMiddleware::class));
                    self::assertSame($locks, $container->get(ScopedFileLock::class));

                    self::assertSame(
                        $maintenanceEnabled,
                        \in_array(
                            MaintenanceMiddleware::class,
                            $stack->build($config['http']),
                            true,
                        ),
                    );

                    foreach (self::MAINTENANCE_COMMANDS as $id) {
                        $command = $container->get($id);

                        self::assertInstanceOf($id, $command);
                        self::assertSame($command, $container->get($id));
                        self::assertSame(
                            $store,
                            new \ReflectionProperty($id, 'stateStore')->getValue($command),
                        );
                    }

                    $fixtures[$index][] = [
                        'container' => $container,
                        'store' => $store,
                        'kernel' => $kernel,
                        'pipeline' => $pipeline,
                    ];
                }

                self::assertFalse(
                    \str_contains($encodedGraph, $paths->applicationRoot()),
                    'maintenance-application-root-in-compiled-graph',
                );
                self::assertFalse(
                    \str_contains($encodedGraph, $paths->artifactRoot()),
                    'maintenance-artifact-root-in-compiled-graph',
                );
            }

            $assertStates = function (bool $firstActive, bool $secondActive) use (
                $fixtures,
                $maintenanceEnabled,
            ): void {
                foreach ($fixtures as $index => $pair) {
                    $active = $index === 0 ? $firstActive : $secondActive;

                    foreach ($pair as $fixture) {
                        $container = $fixture['container'];
                        $store = $fixture['store'];

                        self::assertSame($active, $store->read()['enabled']);
                        self::assertSame($store, $container->get(MaintenanceStateStore::class));
                        self::assertSame($fixture['kernel'], $container->get(HttpKernelInterface::class));
                        self::assertSame($fixture['pipeline'], $container->get(Pipeline::class));

                        $served = $maintenanceEnabled && $active;

                        $this->assertMaintenanceParityResponse(
                            $container,
                            $fixture['kernel'],
                            $served ? ($index === 0 ? 120 : 75) : null,
                            $served
                                ? ($index === 0 ? "Maintenance parity\n" : "Service Unavailable\n")
                                : '',
                        );
                    }
                }
            };

            $assertDefinitionsUnchanged = static function () use (
                $config,
                $descriptors,
                $graph,
            ): void {
                $current = self::definitions($config);

                self::assertSame($descriptors, $current->toDescriptorStream());
                self::assertSame($graph, self::compiler()->compile($current)->toArray());
            };

            $firstStore = $fixtures[0][0]['store'];
            $secondStore = $fixtures[1][1]['store'];

            $assertStates(false, false);

            $firstStore->enable(new MaintenanceMessage(1, 'Maintenance parity', 120));

            $assertStates(true, false);
            $assertDefinitionsUnchanged();

            $secondStore->enable(null);

            $assertStates(true, true);
            $assertDefinitionsUnchanged();

            $fixtures[0][1]['store']->disable();

            $assertStates(false, true);
            $assertDefinitionsUnchanged();

            $fixtures[1][0]['store']->disable();

            $assertStates(false, false);
            $assertDefinitionsUnchanged();

            self::assertFalse(
                \str_contains($encodedGraph, 'Maintenance parity'),
                'maintenance-message-in-compiled-graph',
            );
        } finally {
            HttpParityExternalFactory::$response = null;
            HttpParityExternalFactory::$stream = null;

            foreach ($roots as $root) {
                self::removeMaintenanceRoot($root);
            }
        }
    }

    /** @return iterable<string, array{bool}> */
    public static function maintenanceConfigurations(): iterable
    {
        yield 'maintenance-enabled' => [true];
        yield 'maintenance-disabled' => [false];
    }

    public function testSourceAndCompiledContainersResolveEquivalentDebugDiagnostics(): void
    {
        $token = \bin2hex(\random_bytes(32));
        $digest = \hash('sha256', $token);

        $options = [
            'problemDetails' => true,
            'appEnv' => 'dev',
            'sources' => [
                new ConfigValueSource(
                    type: ConfigSourceType::PackageDefault,
                    root: 'http',
                    sourceId: 'platform/http/config/http.php',
                    keyPath: 'http.factory',
                    precedence: 10,
                ),
            ],
            'http' => [
                'debug' => [
                    'endpoints' => ['enabled' => true],
                    'token_sha256' => $digest,
                    'config' => [
                        'allowlist' => ['http.factory'],
                    ],
                ],
                'proxy' => [
                    'trusted_proxies' => ['2001:db8::/32'],
                ],
            ],
        ];

        $expected = [
            'headers' => [
                'headers' => [
                    'accept' => true,
                    'authorization' => null,
                    'content-type' => false,
                    'cookie' => null,
                    'set-cookie' => null,
                    'user-agent' => false,
                    'x-debug-token' => [
                        'hash' => null,
                        'kind' => 'token',
                        'length' => null,
                        'mode' => 'placeholder',
                        'redacted' => true,
                        'schemaVersion' => 1,
                    ],
                ],
            ],
            'modules' => [
                'modules' => [
                    'core.foundation',
                    'core.kernel',
                    'platform.errors',
                    'platform.http',
                    'platform.problem-details',
                    'platform.redaction',
                ],
            ],
            'config' => [
                'source' => [
                    'precedence' => 10,
                    'redacted' => false,
                    'type' => ConfigSourceType::PackageDefault->value,
                ],
                'type' => 'string',
            ],
        ];

        $referenceBodies = [];

        foreach (
            [
                ['source', false],
                ['compiled', false],
                ['compiled', true],
            ] as [$mode, $artifactGenerationLoaded]
        ) {
            $fixture = SystemEndpointRuntimeFixture::boot(
                $mode,
                fn (string $class): object => $this->createStub($class),
                [
                    ...$options,
                    'artifactGenerationLoaded' => $artifactGenerationLoaded,
                ],
            );

            try {
                $diagnostics = $fixture->container->get(RuntimeDiagnosticsInput::class);

                self::assertInstanceOf(RuntimeDiagnosticsInput::class, $diagnostics);
                self::assertSame('dev', $diagnostics->appEnv());
                self::assertSame(
                    $artifactGenerationLoaded,
                    $diagnostics->artifactGenerationLoaded(),
                );

                $repository = $fixture->container->get(ConfigRepositoryInterface::class);
                self::assertSame(
                    ['127.0.0.1', '::1'],
                    $repository->get('http.debug.allowlist'),
                );

                $proxy = $fixture->container->get(TrustedProxyPolicy::class);
                self::assertTrue($proxy->isTrustedPeer('2001:db8::1'));
                self::assertFalse($proxy->isTrustedPeer('::1'));

                $guard = $fixture->container->get(DebugGuard::class);
                self::assertTrue($guard->isEligible());

                $headers = [
                    'Accept' => ['application/json'],
                    'X-Debug-Token' => [$token],
                ];
                $serverParams = ['REMOTE_ADDR' => '::1'];

                $status = $artifactGenerationLoaded ? 'loaded' : 'unavailable';
                $payloads = [
                    ...$expected,
                    'cache' => [
                        'artifacts' => [
                            'config' => $status,
                            'container' => $status,
                            'generation-manifest' => $status,
                            'module-manifest' => $status,
                        ],
                    ],
                ];

                foreach ($payloads as $operation => $payload) {
                    $request = $fixture->request(
                        'GET',
                        '/_debug/' . $operation,
                        query: $operation === 'config' ? 'key=http.factory' : '',
                        headers: $headers,
                        serverParams: $serverParams,
                    );

                    self::assertTrue($guard->allows($request, $operation));

                    $response = $fixture->router()->dispatch($request);

                    self::assertInstanceOf(ResponseInterface::class, $response);
                    self::assertSame(200, $response->getStatusCode());
                    self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
                    self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));

                    $body = (string) $response->getBody();

                    self::assertSame(
                        \json_encode($payload, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES) . "\n",
                        $body,
                    );
                    self::assertStringNotContainsString($token, $body);
                    self::assertStringNotContainsString($digest, $body);

                    if ($operation !== 'cache' || !$artifactGenerationLoaded) {
                        if ($mode === 'source') {
                            $referenceBodies[$operation] = $body;
                        } else {
                            self::assertSame($referenceBodies[$operation], $body);
                        }
                    }
                }

                $missing = $fixture->request(
                    'GET',
                    '/_debug/config',
                    query: 'key=http.factory.missing',
                    headers: $headers,
                    serverParams: $serverParams,
                );

                self::assertNull($fixture->router()->dispatch($missing));

                $denied = $fixture->request(
                    'GET',
                    '/_debug/headers',
                    serverParams: $serverParams,
                );

                self::assertFalse($guard->allows($denied, 'headers'));

                try {
                    $fixture->router()->dispatch($denied);
                    self::fail('A debug request without a token must be forbidden.');
                } catch (DebugForbiddenException $exception) {
                    self::assertSame('CORETSIA_HTTP_DEBUG_FORBIDDEN', $exception->errorCode());
                    self::assertSame('http-debug-forbidden', $exception->reason());
                }
            } finally {
                $fixture->close();
            }
        }
    }

    public function testDebugAndTrustedProxyConfigurationDoesNotBecomeCompiledDefinitionArguments(): void
    {
        $config = self::config();

        self::assertSame(
            ['127.0.0.1', '::1'],
            $config['http']['debug']['allowlist'],
        );

        $baseline = self::compiler()->compile(self::definitions($config))->toArray();

        $digest = \hash('sha256', \bin2hex(\random_bytes(32)));

        $config['http']['debug']['endpoints']['enabled'] = true;
        $config['http']['debug']['allowlist'] = ['2001:db8::123'];
        $config['http']['debug']['token_sha256'] = $digest;
        $config['http']['debug']['paths']['enabled'] = ['config'];
        $config['http']['debug']['config']['allowlist'] = ['http.factory'];
        $config['http']['proxy']['trusted_proxies'] = ['2001:db8::/32'];

        $set = self::definitions($config);
        $graph = self::compiler()->compile($set);

        new ContainerGraphCompletenessValidator()->validate($graph, $set);

        self::assertSame($baseline, $graph->toArray());

        $serialized = \json_encode($graph->toArray(), \JSON_THROW_ON_ERROR);

        foreach (
            [
                $digest,
                '2001:db8::123',
                '2001:db8::',
                'http.factory',
            ] as $literal
        ) {
            self::assertStringNotContainsString($literal, $serialized);
        }

        [$source, $compiled] = self::containers($set, $config);

        foreach ([$source, $compiled] as $container) {
            self::assertInstanceOf(DebugGuard::class, $container->get(DebugGuard::class));

            $proxy = $container->get(TrustedProxyPolicy::class);

            self::assertTrue($proxy->isTrustedPeer('2001:db8::1'));
            self::assertFalse($proxy->isTrustedPeer('2001:db9::1'));
        }
    }

    #[DataProvider('forbiddenDebugDefinitionLiterals')]
    public function testDebugConfigurationDoesNotRelaxCanonicalDefinitionSecurity(
        string $literal,
    ): void {
        $definitions = new ContainerDefinitionBuilder();

        $this->expectException(ContainerDefinitionInvalidException::class);
        $this->expectExceptionMessage(ContainerDefinitionInvalidException::REASON_DEFINITION_INVALID);

        $definitions->classService(
            TrustedProxyPolicy::class,
            TrustedProxyPolicy::class,
            [[$literal]],
        );
    }

    /** @return iterable<string, array{string}> */
    public static function forbiddenDebugDefinitionLiterals(): iterable
    {
        yield 'ipv6-loopback' => ['::1'];
        yield 'ipv6-network' => ['2001:db8::/32'];
        yield 'sensitive-literal' => ['token=secret'];
    }

    public function testExternalDoesNotContributeAnyFactoryReplacementBeforeApplicationBindings(): void
    {
        $definitions = new ContainerDefinitionBuilder();
        new HttpServiceProvider()->define($definitions, new ContainerDefinitionContext(self::config()));
        $operations = $definitions->build()->toDescriptorStream();
        $builtInFactoryClasses = [];
        foreach (HttpRuntimeEntrypointGuard::BUILTIN_FACTORY_CLASSES as $classes) {
            $builtInFactoryClasses = [...$builtInFactoryClasses, ...\array_values($classes)];
        }

        foreach ($operations as $operation) {
            self::assertFalse(
                ($operation['kind'] ?? null) === 'alias'
                && \in_array(
                    $operation['alias'],
                    [
                        ResponseFactoryInterface::class,
                        StreamFactoryInterface::class,
                        ServerRequestFactoryInterface::class,
                        UriFactoryInterface::class,
                    ],
                    true,
                ),
            );
            self::assertFalse(
                ($operation['kind'] ?? null) === 'service.class'
                && \in_array($operation['id'], $builtInFactoryClasses, true),
            );
        }
    }

    public function testSwitchingExplicitFactoryChangesCompiledGraphWithoutChangingHttpMiddlewareDefinitions(): void
    {
        $a = self::compiler()->compile(self::definitions(self::config('nyholm')))->toArray();
        $b = self::compiler()->compile(self::definitions(self::config('slim')))->toArray();

        foreach (
            [
                ResponseFactoryInterface::class,
                StreamFactoryInterface::class,
                ServerRequestFactoryInterface::class,
                UriFactoryInterface::class,
            ] as $contract
        ) {
            self::assertNotSame($a['aliases'][$contract], $b['aliases'][$contract]);
        }

        self::assertNotSame($a['aliases'][StreamFactoryInterface::class], $b['aliases'][StreamFactoryInterface::class]);
        self::assertSame($a['tags'], $b['tags']);
        foreach (
            [
                HttpKernel::class,
                RequestIdPolicy::class,
                ...self::COMPLETION_SERVICES,
                ...self::TERMINAL_SERVICES,
                Pipeline::class,
            ] as $id
        ) {
            self::assertSame($a['services'][$id], $b['services'][$id]);
        }
    }

    public function testExternalMissingFactoryIsRejectedDuringContainerCompilation(): void
    {
        $definitions = new ContainerDefinitionBuilder();
        new FoundationServiceProvider()->define($definitions, new ContainerDefinitionContext(self::config()));
        new RedactionServiceProvider()->define($definitions, new ContainerDefinitionContext(self::config()));
        new HttpServiceProvider()->define($definitions, new ContainerDefinitionContext(self::config()));
        $definitions
            ->classService(KernelRuntimeInterface::class, HttpParityKernelRuntime::class)
            ->classService(RuntimeDriverResolver::class, RuntimeDriverResolver::class);
        $set = $definitions->build();
        try {
            self::compiler()->compile($set);
            self::fail('Missing external PSR-17 bindings must prevent container compilation.');
        } catch (ContainerCompileFailedException $exception) {
            self::assertSame(ContainerCompileFailedException::REASON_GRAPH_INVALID, $exception->reason());
        }
    }

    public function testLaterBindingWinsForExternalServicesAndAliasesInSourceAndCompiledContainers(): void
    {
        $config = self::config();
        $config['http']['metrics']['enabled'] = false;

        $definitions = new ContainerDefinitionBuilder();
        new FoundationServiceProvider()->define($definitions, new ContainerDefinitionContext($config));
        new RedactionServiceProvider()->define($definitions, new ContainerDefinitionContext($config));
        new HttpServiceProvider()->define($definitions, new ContainerDefinitionContext($config));

        $definitions
            ->classService(KernelRuntimeInterface::class, HttpParityKernelRuntime::class)
            ->classService(RuntimeDriverResolver::class, RuntimeDriverResolver::class)
            ->classService(HttpParityExternalFactory::class, HttpParityExternalFactory::class)
            ->classService(HttpParityOverrideFactory::class, HttpParityOverrideFactory::class)
            ->alias(ResponseFactoryInterface::class, HttpParityExternalFactory::class)
            ->alias(StreamFactoryInterface::class, HttpParityExternalFactory::class)
            ->alias(ResponseFactoryInterface::class, HttpParityOverrideFactory::class)
            ->alias(StreamFactoryInterface::class, HttpParityOverrideFactory::class)
            ->classMethodFactory(
                FrozenClock::class,
                HttpParityClockFixture::class,
                'create',
            )
            ->alias(ClockInterface::class, FrozenClock::class);

        [$source, $compiled] = self::containers($definitions->build(), $config);

        try {
            foreach ([$source, $compiled] as $container) {
                $factory = $container->get(ResponseFactoryInterface::class);
                self::assertInstanceOf(HttpParityOverrideFactory::class, $factory);
                self::assertSame(
                    $factory,
                    $container->get(StreamFactoryInterface::class),
                );
                self::assertSame(
                    $factory,
                    $container->get(HttpParityOverrideFactory::class),
                );

                $originalFactory = $container->get(HttpParityExternalFactory::class);
                self::assertInstanceOf(HttpParityExternalFactory::class, $originalFactory);
                self::assertNotSame($originalFactory, $factory);

                $clock = $container->get(ClockInterface::class);
                self::assertInstanceOf(FrozenClock::class, $clock);
                self::assertSame($container->get(FrozenClock::class), $clock);
                self::assertNotSame($container->get(SystemClock::class), $clock);
                self::assertSame(1700000000, $clock->now()->getTimestamp());

                $this->assertTerminalServiceBindings($container, false);

                $terminal = $container->get(RequestHandlerInterface::class);
                self::assertInstanceOf(FallbackRouterHandler::class, $terminal);

                foreach (
                    [
                        ['/', 404, null, ''],
                        ['/ping', 200, 'application/json', "{\"ok\":true,\"ts\":1700000000}\n"],
                        ['/_alive', 200, 'text/plain; charset=utf-8', 'ALIVE'],
                        ['/health', 501, 'application/json', "{\"error\":\"owner missing\"}\n"],
                        ['/health/ready', 501, 'application/json', "{\"error\":\"owner missing\"}\n"],
                        ['/metrics', 501, 'text/plain; charset=utf-8', "owner missing\n"],
                        ['/unmatched', 404, null, ''],
                        ['/_debug/toolbar', 404, null, ''],
                    ] as [$path, $status, $contentType, $body]
                ) {
                    $this->assertTerminalEndpointParityResponse(
                        $terminal,
                        $factory,
                        $path,
                        $status,
                        $contentType,
                        $body,
                    );
                }

                $factory->lastResponseCode = null;
                $factory->lastStreamContent = null;
                HttpParityExternalFactory::$response = null;
                HttpParityExternalFactory::$stream = null;

                $uri = $this->createStub(UriInterface::class);
                $uri->method('getPath')->willReturn('/error');

                $request = $this->createStub(ServerRequestInterface::class);
                $request->method('getMethod')->willReturn('GET');
                $request->method('getUri')->willReturn($uri);

                try {
                    $terminal->handle($request);
                    self::fail('The intentional endpoint failure must be propagated.');
                } catch (IntentionalErrorException $exception) {
                    self::assertSame(
                        'CORETSIA_HTTP_INTENTIONAL_ERROR',
                        $exception->errorCode(),
                    );
                    self::assertSame('http-intentional-error', $exception->reason());
                    self::assertNull($exception->getPrevious());
                }

                self::assertNull($factory->lastResponseCode);
                self::assertNull($factory->lastStreamContent);
                self::assertNull($originalFactory->lastResponseCode);
                self::assertNull($originalFactory->lastStreamContent);

                $this->assertTerminalServiceBindings($container, false);
            }
        } finally {
            HttpParityExternalFactory::$response = null;
            HttpParityExternalFactory::$stream = null;
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testOverriddenBuiltInSelectionFailsReadinessInBothContainerModes(): void
    {
        $selected = HttpRuntimeEntrypointGuard::BUILTIN_FACTORY_CLASSES['nyholm']['response'];
        if (!\class_exists($selected)) {
            \class_alias(HttpParityVendorMarker::class, $selected);
        }
        $config = self::config('nyholm');
        $definitions = self::definitions($config, true);
        [$source, $compiled] = self::containers($definitions, $config);
        foreach ([$source, $compiled] as $container) {
            $this->expectFactoryMismatch($container, $config);
        }

        $serviceDefinitions = new ContainerDefinitionBuilder();
        $context = new ContainerDefinitionContext($config);
        new FoundationServiceProvider()->define($serviceDefinitions, $context);
        new RedactionServiceProvider()->define($serviceDefinitions, $context);
        new HttpServiceProvider()->define($serviceDefinitions, $context);
        $serviceDefinitions
            ->classService(KernelRuntimeInterface::class, HttpParityKernelRuntime::class)
            ->classService(RuntimeDriverResolver::class, RuntimeDriverResolver::class)
            ->classService($selected, HttpParityExternalFactory::class);

        [$source, $compiled] = self::containers($serviceDefinitions->build(), $config);
        foreach ([$source, $compiled] as $container) {
            self::assertInstanceOf(HttpParityExternalFactory::class, $container->get($selected));
            $this->expectFactoryMismatch($container, $config);
        }
    }

    private function assertTerminalServiceBindings(
        Container $container,
        bool $metricsEnabled,
    ): void {
        $responses = $container->get(FallbackResponses::class);
        $router = $container->get(FallbackRouter::class);
        $handler = $container->get(FallbackRouterHandler::class);

        self::assertInstanceOf(FallbackResponses::class, $responses);
        self::assertInstanceOf(FallbackRouter::class, $router);
        self::assertInstanceOf(FallbackRouterHandler::class, $handler);

        self::assertSame($responses, $container->get(FallbackResponses::class));
        self::assertSame($router, $container->get(FallbackRouter::class));
        self::assertSame($handler, $container->get(FallbackRouterHandler::class));
        self::assertSame($handler, $container->get(RequestHandlerInterface::class));

        self::assertSame(
            $container->get(ResponseFactoryInterface::class),
            new \ReflectionProperty(FallbackResponses::class, 'responses')->getValue($responses),
        );
        self::assertSame(
            $container->get(StreamFactoryInterface::class),
            new \ReflectionProperty(FallbackResponses::class, 'streams')->getValue($responses),
        );

        self::assertSame(
            $responses,
            new \ReflectionProperty(FallbackRouter::class, 'responses')->getValue($router),
        );
        self::assertSame(
            $container->get(ClockInterface::class),
            new \ReflectionProperty(FallbackRouter::class, 'clock')->getValue($router),
        );
        self::assertSame(
            $container->get(MeterPortInterface::class),
            new \ReflectionProperty(FallbackRouter::class, 'meter')->getValue($router),
        );
        self::assertSame(
            $metricsEnabled,
            new \ReflectionProperty(FallbackRouter::class, 'metricsEnabled')->getValue($router),
        );
        self::assertSame(
            $container->get(DebugRouter::class),
            new \ReflectionProperty(FallbackRouter::class, 'debug')->getValue($router),
        );

        self::assertSame(
            $responses,
            new \ReflectionProperty(FallbackRouterHandler::class, 'responses')->getValue($handler),
        );
        self::assertSame(
            $router,
            new \ReflectionProperty(FallbackRouterHandler::class, 'router')->getValue($handler),
        );
    }

    private function assertTerminalEndpointParityResponse(
        RequestHandlerInterface $terminal,
        HttpParityExternalFactory $factory,
        string $path,
        int $status,
        ?string $contentType,
        string $body,
    ): void {
        $uri = $this->createStub(UriInterface::class);
        $uri->method('getPath')->willReturn($path);

        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getMethod')->willReturn('GET');
        $request->method('getUri')->willReturn($uri);

        $stream = $this->createStub(StreamInterface::class);
        $stream->method('__toString')->willReturn($body);

        $response = $this->createMock(ResponseInterface::class);
        $finalResponse = $this->createStub(ResponseInterface::class);
        $finalResponse->method('getStatusCode')->willReturn($status);
        $finalResponse->method('getBody')->willReturn($stream);

        if ($contentType === null) {
            $response->expects(self::never())->method('withHeader');
            $response->expects(self::once())
                ->method('withBody')
                ->with(self::identicalTo($stream))
                ->willReturn($finalResponse);
        } else {
            $typedResponse = $this->createMock(ResponseInterface::class);
            $cacheControlledResponse = $this->createMock(ResponseInterface::class);

            $response->expects(self::once())
                ->method('withHeader')
                ->with('Content-Type', $contentType)
                ->willReturn($typedResponse);
            $response->expects(self::never())->method('withBody');

            $typedResponse->expects(self::once())
                ->method('withHeader')
                ->with('Cache-Control', 'no-store')
                ->willReturn($cacheControlledResponse);
            $typedResponse->expects(self::never())->method('withBody');

            $cacheControlledResponse->expects(self::never())->method('withHeader');
            $cacheControlledResponse->expects(self::once())
                ->method('withBody')
                ->with(self::identicalTo($stream))
                ->willReturn($finalResponse);
        }

        $factory->lastResponseCode = null;
        $factory->lastStreamContent = null;
        HttpParityExternalFactory::$stream = $stream;
        HttpParityExternalFactory::$response = $response;

        $actual = $terminal->handle($request);

        self::assertSame($finalResponse, $actual);
        self::assertSame($status, $actual->getStatusCode());
        self::assertSame($status, $factory->lastResponseCode);
        self::assertSame($stream, $actual->getBody());
        self::assertSame($body, $factory->lastStreamContent);
        self::assertSame($body, (string) $actual->getBody());
    }

    private function assertMaintenanceParityResponse(
        Container $container,
        HttpKernel $kernel,
        ?int $retryAfterSeconds,
        string $expectedBody,
    ): void {
        $expectedStatus = $retryAfterSeconds === null ? 404 : 503;

        $stream = $this->createStub(StreamInterface::class);
        $stream->method('isSeekable')->willReturn(true);
        $stream->method('isReadable')->willReturn(true);
        $stream->method('tell')->willReturn(0);
        $stream->method('eof')->willReturn(true);

        $uri = $this->createStub(UriInterface::class);
        $uri->method('getPath')->willReturn('/maintenance-parity');

        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getMethod')->willReturn('GET');
        $request->method('getUri')->willReturn($uri);
        $request->method('getBody')->willReturn($stream);
        $request->method('getHeader')->willReturn([]);
        $request->method('hasHeader')->willReturn(false);

        $headers = [];
        $response = $this->createMock(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn($expectedStatus);
        $response->expects(self::once())->method('withBody')->with($stream)->willReturnSelf();

        $response->expects(self::exactly($retryAfterSeconds === null ? 0 : 3))
            ->method('withHeader')
            ->willReturnCallback(
                static function (string $name, mixed $value) use ($response, &$headers): ResponseInterface {
                    $headers[$name] = $value;

                    return $response;
                },
            );

        HttpParityExternalFactory::$stream = $stream;
        HttpParityExternalFactory::$response = $response;

        $factory = $container->get(HttpParityExternalFactory::class);
        self::assertInstanceOf(HttpParityExternalFactory::class, $factory);

        $factory->lastResponseCode = null;
        $factory->lastStreamContent = null;

        $actual = $kernel->handle($request);

        self::assertSame($response, $actual);
        self::assertSame($expectedStatus, $actual->getStatusCode());
        self::assertSame($expectedStatus, $factory->lastResponseCode);
        self::assertSame($expectedBody, $factory->lastStreamContent);

        self::assertSame(
            $retryAfterSeconds === null
                ? []
                : [
                'Content-Type' => 'text/plain; charset=utf-8',
                'Cache-Control' => 'no-store',
                'Retry-After' => (string) $retryAfterSeconds,
            ],
            $headers,
        );
    }

    private static function assertPolicyResolutionFails(
        Container $container,
        string $serviceId,
        string $reason,
        string $semanticReason,
    ): void {
        try {
            $container->get($serviceId);
            self::fail('invalid-policy-must-fail-during-resolution:' . $serviceId);
        } catch (ContainerException $actual) {
            self::assertSame($reason, $actual->reason());

            if ($reason === 'container-definition-factory-failed') {
                $previous = $actual->getPrevious();
                self::assertInstanceOf(\InvalidArgumentException::class, $previous);
                self::assertSame($semanticReason, $previous->getMessage());
            }
        }
    }

    private static function removeMaintenanceRoot(string $root): void
    {
        $entries = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $root,
                \FilesystemIterator::SKIP_DOTS,
            ),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                @\rmdir($entry->getPathname());
            } else {
                @\unlink($entry->getPathname());
            }
        }

        @\rmdir($root);
    }

    private function expectFactoryMismatch(Container $container, array $config): void
    {
        try {
            $container->get(HttpRuntimeEntrypointGuard::class)->assertEntrypointAllowed(
                new ArrayConfigRepository($config, []),
                self::plan(),
                RuntimeDriverContributions::fromDrivers([], []),
                $container,
            );
        } catch (\RuntimeException $exception) {
            self::assertSame('http-factory-selection-mismatch', $exception->getMessage());

            return;
        }
        self::fail('An overridden built-in factory must fail HTTP readiness.');
    }

    /** @return array<string, mixed> */
    private static function config(string $factory = 'external'): array
    {
        $http = require __DIR__ . '/../../config/http.php';
        $http['factory'] = $factory;
        $http['maintenance']['enabled'] = false;

        return [
            'foundation' => require \dirname(__DIR__, 4) . '/core/foundation/config/foundation.php',
            'http' => $http,
            'kernel' => ['runtime' => ['http_driver' => 'http.classic']],
        ];
    }

    /** @return array<string, mixed> */
    private static function requestIdConfig(bool $enabled): array
    {
        $config = self::config();
        $config['foundation']['ids']['default'] = 'uuid';
        $config['http']['request_id'] = [
            'enabled' => $enabled,
            'header_name' => 'X-Edge-Request-Id',
            'accept_from_upstream' => true,
            'max_length' => 64,
        ];

        return $config;
    }

    private static function definitions(
        array $config,
        bool $overrideBuiltIn = false,
        bool $httpApp = false,
    ): ContainerDefinitionSet {
        $definitions = new ContainerDefinitionBuilder();
        $context = new ContainerDefinitionContext($config);
        new FoundationServiceProvider()->define($definitions, $context);
        new RedactionServiceProvider()->define($definitions, $context);
        new HttpServiceProvider()->define($definitions, $context);
        $definitions
            ->classService(KernelRuntimeInterface::class, HttpParityKernelRuntime::class)
            ->classService(RuntimeDriverResolver::class, RuntimeDriverResolver::class);
        if ($config['http']['factory'] === 'external' || $overrideBuiltIn) {
            $definitions->classService(HttpParityExternalFactory::class, HttpParityExternalFactory::class);
            $definitions->alias(ResponseFactoryInterface::class, HttpParityExternalFactory::class);
            $definitions->alias(StreamFactoryInterface::class, HttpParityExternalFactory::class);
        }

        if ($httpApp) {
            new ErrorsServiceProvider()->define($definitions, $context);
            new ProblemDetailsServiceProvider()->define($definitions, $context);
            new HttpAppServiceProvider()->define($definitions, $context);
            $definitions->classService(RouterInterface::class, HttpParityRouter::class);
        }

        return $definitions->build();
    }

    private static function compiler(): ContainerCompiler
    {
        return new ContainerCompiler(new NoopTracer(), new NoopMeter(), new NoopLogger(), new Stopwatch());
    }

    /** @return array{Container, Container} */
    private static function containers(
        ContainerDefinitionSet $set,
        array $config,
        ?RuntimePathContext $paths = null,
        ?ModulePlan $plan = null,
    ): array {
        $paths ??= new RuntimePathContext('/test', '/test/var/cache');
        $plan ??= self::plan();
        $diagnostics = new RuntimeDiagnosticsInput('test', false);

        $builder = new ContainerBuilder($config);
        $builder->instance(ConfigRepositoryInterface::class, new ArrayConfigRepository($config, []));
        $builder->instance(TagRegistry::class, $builder->tagRegistry());
        $builder->instance(ModulePlan::class, $plan);
        $builder->instance(RuntimeDiagnosticsInput::class, $diagnostics);
        $builder->instance(RuntimePathContext::class, $paths);
        $source = $builder->applyDefinitions($set)->build();
        $graph = self::compiler()->compile($set);
        new ContainerGraphCompletenessValidator()->validate($graph, $set);
        $envelope = new ArtifactEnvelopeFactory()->container(
            \str_repeat('a', 64),
            ['kind' => 'compiled', 'compiled' => true, ...$graph->toArray()],
        );
        $compiled = new CompiledContainerFactory(new ArtifactSchemaValidator())->buildFromEnvelope(
            $envelope,
            new RuntimeContainerSeedSet([
                ConfigRepositoryInterface::class => new ArrayConfigRepository($config, []),
                ModulePlan::class => $plan,
                RuntimeDiagnosticsInput::class => $diagnostics,
                RuntimePathContext::class => $paths,
            ]),
        );

        return [$source, $compiled];
    }

    private static function httpAppPlan(): ModulePlan
    {
        $foundation = ModuleId::fromString('core.foundation');
        $kernel = ModuleId::fromString('core.kernel');
        $redaction = ModuleId::fromString('platform.redaction');
        $errors = ModuleId::fromString('platform.errors');
        $http = ModuleId::fromString('platform.http');
        $problemDetails = ModuleId::fromString('platform.problem-details');
        $routing = ModuleId::fromString('platform.routing');
        $httpApp = ModuleId::fromString('platform.http-app');
        $order = [$foundation, $kernel, $redaction, $errors, $http, $problemDetails, $routing, $httpApp];

        return new ModulePlan('web', $order, [], $order, [
            new ModulePlanEntry($foundation, 'coretsia/core-foundation'),
            new ModulePlanEntry($kernel, 'coretsia/core-kernel', [$foundation]),
            new ModulePlanEntry($redaction, 'coretsia/platform-redaction', [$foundation]),
            new ModulePlanEntry($errors, 'coretsia/platform-errors', [$foundation, $redaction]),
            new ModulePlanEntry($http, 'coretsia/platform-http', [$foundation, $kernel, $redaction]),
            new ModulePlanEntry($problemDetails, 'coretsia/platform-problem-details', [$foundation, $errors]),
            new ModulePlanEntry($routing, 'coretsia/platform-routing', [$foundation, $kernel, $redaction]),
            new ModulePlanEntry(
                $httpApp,
                'coretsia/platform-http-app',
                [$foundation, $errors, $http, $problemDetails, $routing],
            ),
        ]);
    }

    private static function plan(): ModulePlan
    {
        $redaction = ModuleId::fromString('platform.redaction');
        $http = ModuleId::fromString('platform.http');

        return new ModulePlan(
            app: 'web',
            enabled: [$redaction, $http],
            excluded: [],
            topologicalOrder: [$redaction, $http],
            modules: [
                new ModulePlanEntry($redaction, 'coretsia/platform-redaction'),
                new ModulePlanEntry($http, 'coretsia/platform-http', [$redaction]),
            ],
        );
    }
}

/** Test-only format-neutral routing port for Pipeline construction parity. */
final class HttpParityRouter implements RouterInterface
{
    public function match(string $method, string $path, ?string $host = null): ?RouteMatch
    {
        throw new \LogicException('http-parity-router-must-not-match');
    }

    public function allowedMethods(string $path, ?string $host = null): array
    {
        throw new \LogicException('http-parity-router-must-not-enumerate');
    }
}

/** A test-only PSR-17 implementation; no runtime factory package is required. */
class HttpParityExternalFactory implements
    ResponseFactoryInterface,
    StreamFactoryInterface,
    ServerRequestFactoryInterface,
    UriFactoryInterface
{
    public static ?ResponseInterface $response = null;
    public static ?StreamInterface $stream = null;
    public ?int $lastResponseCode = null;
    public ?string $lastStreamContent = null;

    public function createResponse(int $code = 200, string $reasonPhrase = ''): ResponseInterface
    {
        $this->lastResponseCode = $code;
        return self::$response ?? throw new \LogicException('http-parity-response-not-set');
    }

    public function createStream(string $content = ''): StreamInterface
    {
        $this->lastStreamContent = $content;

        return self::$stream ?? throw new \LogicException('http-parity-stream-not-set');
    }

    public function createStreamFromFile(string $filename, string $mode = 'r'): StreamInterface
    {
        throw new \LogicException('http-parity-file-unsupported');
    }

    public function createStreamFromResource($resource): StreamInterface
    {
        throw new \LogicException('http-parity-resource-unsupported');
    }

    public function createServerRequest(
        string $method,
        $uri,
        array $serverParams = [],
    ): ServerRequestInterface {
        throw new \LogicException('http-parity-server-request-unsupported');
    }

    public function createUri(string $uri = ''): UriInterface
    {
        throw new \LogicException('http-parity-uri-unsupported');
    }
}

final class HttpParityOverrideFactory extends HttpParityExternalFactory
{
}

final class HttpParityClockFixture
{
    public static function create(): FrozenClock
    {
        return new FrozenClock(new \DateTimeImmutable('@1700000000'));
    }
}

final class HttpParityVendorMarker
{
}

/** Test-only KernelRuntime boundary; production KernelRuntime is not replaced. */
final class HttpParityKernelRuntime implements KernelRuntimeInterface
{
    public int $begins = 0;
    public int $completions = 0;
    public ?string $lastOutcome = null;

    public function runUnitOfWork(string $type, callable $body, array $attributes = []): mixed
    {
        throw new \LogicException('http-parity-low-level-api-required');
    }

    public function beginUnitOfWork(string $type, array $attributes = []): UnitOfWorkHandle
    {
        ++$this->begins;

        return new UnitOfWorkHandle([
            'attributes' => $attributes,
            'correlationId' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
            'type' => $type,
            'uowId' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
        ]);
    }

    public function afterUnitOfWork(
        UnitOfWorkHandle $handle,
        string $outcome,
        ?\Throwable $error = null,
        array $extensions = [],
    ): array {
        ++$this->completions;
        $this->lastOutcome = $outcome;

        return [];
    }
}
