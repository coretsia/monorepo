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

namespace Coretsia\Platform\Http\Tests\Contract;

use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Observability\CorrelationIdProviderInterface;
use Coretsia\Foundation\Context\ContextStore;
use Coretsia\Foundation\Id\IdGeneratorInterface;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Platform\Http\Cors\CorsPolicy;
use Coretsia\Platform\Http\Cors\CorsRequestState;
use Coretsia\Platform\Http\HttpKernel;
use Coretsia\Platform\Http\Middleware\HttpMiddlewareStackBuilder;
use Coretsia\Platform\Http\Middleware\Pipeline;
use Coretsia\Platform\Http\Observability\HttpAccessLogWriter;
use Coretsia\Platform\Http\Observability\HttpRequestMetricsRecorder;
use Coretsia\Platform\Http\Observability\HttpRequestSpanRecorder;
use Coretsia\Platform\Http\RequestId\RequestIdPolicy;
use Coretsia\Platform\Http\Response\HttpResponseFinalizer;
use Coretsia\Platform\Http\SecurityHeaders\SecurityHeadersPolicy;
use Coretsia\Platform\Http\Tests\Support\SystemEndpointRuntimeFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class CorsHeadersDeterministicOrderContractTest extends TestCase
{
    private const string CORRELATION = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    private const string REQUEST_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAW';
    private const string ORIGIN = 'https://client.example.test';
    private const array OWNED = [
        'Access-Control-Allow-Origin',
        'Access-Control-Allow-Credentials',
        'Access-Control-Allow-Methods',
        'Access-Control-Allow-Headers',
        'Access-Control-Expose-Headers',
        'Access-Control-Max-Age',
    ];
    private const array PREFLIGHT = [
        'Access-Control-Allow-Origin' => self::ORIGIN,
        'Access-Control-Allow-Credentials' => 'true',
        'Access-Control-Allow-Methods' => 'POST',
        'Access-Control-Allow-Headers' => 'authorization, content-type',
        'Access-Control-Max-Age' => '600',
    ];
    private const array SIMPLE = [
        'Access-Control-Allow-Origin' => self::ORIGIN,
        'Access-Control-Allow-Credentials' => 'true',
        'Access-Control-Expose-Headers' => 'x-correlation-id, x-request-id',
    ];
    private const string PREFLIGHT_VARY = 'Origin, Access-Control-Request-Method, Access-Control-Request-Headers';
    private const array SECURITY = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'no-referrer',
        'Permissions-Policy' => 'geolocation=()',
        'Content-Security-Policy' => "default-src 'none'",
    ];

    public function testOwnedHeadersAreSharedWithCorrelationCollisionProtection(): void
    {
        self::assertSame(self::OWNED, CorsPolicy::RESPONSE_HEADER_NAMES);
        $reflection = new \ReflectionClass(HttpResponseFinalizer::class);
        $protected = $reflection->getMethod('isProtectedHeader');
        $staticHeaders = $reflection->getConstant('PROTECTED_HEADERS');
        $file = $reflection->getFileName();
        self::assertIsString($file);
        $source = \file($file);
        self::assertIsArray($source);
        foreach (['isProtectedHeader', 'finalizeCors'] as $methodName) {
            $method = $reflection->getMethod($methodName);
            $code = '';
            $methodSource = \implode(
                '',
                \array_slice(
                    $source,
                    $method->getStartLine() - 1,
                    $method->getEndLine() - $method->getStartLine() + 1,
                ),
            );
            foreach (\token_get_all("<?php\n" . $methodSource) as $token) {
                if (\is_array($token) && \in_array($token[0], [\T_COMMENT, \T_DOC_COMMENT], true)) {
                    continue;
                }
                $code .= \is_array($token) ? $token[1] : $token;
            }
            self::assertSame(1, \preg_match('/\bforeach\s*\(\s*(.*?)\s+as\b/s', $code, $matches));
            self::assertSame('CorsPolicy::RESPONSE_HEADER_NAMES', $matches[1]);
        }
        foreach (CorsPolicy::RESPONSE_HEADER_NAMES as $name) {
            // The separate correlation-id name grammar would also reject these names.
            // Exercise the collision predicate itself, not merely that grammar.
            self::assertFalse(isset($staticHeaders[\strtolower($name)]));
            foreach ([$name, \strtolower($name), \strtoupper($name)] as $candidate) {
                self::assertTrue($protected->invoke(null, $candidate));
                try {
                    $this->finalizer(false, false, $candidate);
                    self::fail('CORS-owned correlation header must be rejected.');
                } catch (\InvalidArgumentException $failure) {
                    self::assertSame('http-correlation-header-invalid', $failure->getMessage());
                }
            }
        }
        self::assertFalse($protected->invoke(null, 'X-Correlation-Id'));
    }

    #[DataProvider('decisions')]
    public function testExactImmutableMutationOrder(
        ?string $operation,
        bool $options,
        ?array $headers,
        int $status,
        array $grants,
        string $vary,
    ): void {
        $state = new CorsRequestState($options);
        if ($operation !== null) {
            // Reverse insertion order to ensure finalization consumes the canonical list.
            $state->complete($operation, $headers === null ? null : \array_reverse($headers, true));
        }
        $steps = self::steps($grants, $vary);
        [$first, $last] = $this->mutationChain($steps, $status);
        [$finalizer, $selected] = $this->finalizer(true, true);
        self::assertSame($last, $finalizer->finalize($first, $selected, $state));
    }

    /** @return iterable<string, array{?string, bool, ?array, int, array, string}> */
    public static function decisions(): iterable
    {
        yield 'preflight' => ['preflight', true, self::PREFLIGHT, 204, self::PREFLIGHT, self::PREFLIGHT_VARY];
        yield 'replaced-preflight' => ['preflight', true, self::PREFLIGHT, 200, [], self::PREFLIGHT_VARY];
        yield 'simple' => ['simple', false, self::SIMPLE, 200, self::SIMPLE, 'Origin'];
        yield 'ordinary-options' => ['simple', true, self::SIMPLE, 200, self::SIMPLE, 'Origin'];
        yield 'blocked-preflight' => ['preflight', true, null, 403, [], self::PREFLIGHT_VARY];
        yield 'blocked-simple' => ['simple', false, null, 403, [], 'Origin'];
        yield 'undecided-options' => [null, true, null, 204, [], self::PREFLIGHT_VARY];
        yield 'undecided-other' => [null, false, null, 503, [], 'Origin'];
    }

    #[DataProvider('decisions')]
    public function testCaseInsensitiveReplacementPreservesUnownedHeaders(
        ?string $operation,
        bool $options,
        ?array $headers,
        int $status,
        array $grants,
        string $vary,
    ): void {
        $fixture = SystemEndpointRuntimeFixture::boot(
            'source',
            fn (string $class): object => $this->createStub($class),
        );
        try {
            $input = $fixture->factories()->createResponse($status)->withHeader('X-Application', 'kept');
            foreach (self::OWNED as $name) {
                $input = $input->withHeader(\strtolower($name), ['downstream', 'second']);
            }
            $original = $input->getHeaders();
            $state = new CorsRequestState($options);
            if ($operation !== null) {
                $state->complete($operation, $headers);
            }
            [$finalizer] = $this->finalizer(false, false);
            $actual = $finalizer->finalize($input, null, $state);
            self::assertSame($original, $input->getHeaders());
            self::assertSame(self::OWNED, $fixture->factories()->headerRemovals);
            foreach (self::OWNED as $name) {
                self::assertSame(isset($grants[$name]) ? [$grants[$name]] : [], $actual->getHeader(\strtoupper($name)));
            }
            self::assertSame(['kept'], $actual->getHeader('X-Application'));
            self::assertSame([$vary], $actual->getHeader('Vary'));
            self::assertSame($status, $actual->getStatusCode());
        } finally {
            $fixture->close();
        }
    }

    #[DataProvider('varyCases')]
    public function testVaryMergeUsesFirstOccurrenceAndFailsSafe(array $values, bool $preflight, string $expected): void
    {
        $input = $this->createMock(ResponseInterface::class);
        $result = $this->createStub(ResponseInterface::class);
        $input->method('hasHeader')->willReturnCallback(static fn (string $name): bool => $name === 'Vary');
        $input->method('getHeader')->willReturn($values);
        $input->expects(self::never())->method('withoutHeader');
        $input->expects(self::never())->method('withAddedHeader');
        $input->expects(self::once())->method('withHeader')->with('Vary', $expected)->willReturn($result);
        $state = new CorsRequestState($preflight);
        [$finalizer] = $this->finalizer(false, false);
        self::assertSame($result, $finalizer->finalize($input, null, $state));
    }

    /** @return iterable<string, array{array, bool, string}> */
    public static function varyCases(): iterable
    {
        yield 'simple' => [
            ['Accept-Encoding, origin', "\tACCEPT-ENCODING, X-Mode"],
            false,
            'Accept-Encoding, origin, X-Mode',
        ];
        yield 'preflight' => [
            ['accept-encoding, ORIGIN', 'access-control-request-headers, Accept-Encoding'],
            true,
            'accept-encoding, ORIGIN, access-control-request-headers, Access-Control-Request-Method',
        ];
        foreach (
            [
                [],
                [''],
                ['Accept-Encoding,'],
                [',Origin'],
                ['Origin,,Accept'],
                ['a b'],
                ["x\r\ny"],
                [42],
                ['*'],
                ['Accept, *', 'Origin'],
            ] as $index => $values
        ) {
            foreach ([false, true] as $preflight) {
                yield $index . '-' . (int) $preflight => [$values, $preflight, '*'];
            }
        }
    }

    public function testDisabledCorsDoesNotReadOrMutateOwnedHeadersOrVary(): void
    {
        $input = $this->createMock(ResponseInterface::class);
        foreach (['hasHeader', 'getHeader', 'withoutHeader', 'withHeader', 'withAddedHeader'] as $method) {
            $input->expects(self::never())->method($method);
        }
        [$finalizer] = $this->finalizer(false, false);
        self::assertSame($input, $finalizer->finalize($input));
    }

    #[DataProvider('mutationFailures')]
    public function testFailureStopsEverySubsequentMutationAndPropagates(int $index, bool $invalid): void
    {
        $steps = self::steps(self::PREFLIGHT, self::PREFLIGHT_VARY);
        $failure = new \RuntimeException('synthetic-finalization-failure');
        [$input] = $this->mutationChain($steps, 204, $index, $invalid, $failure);
        [$finalizer, $selected] = $this->finalizer(true, true);
        $state = new CorsRequestState(true);
        $state->complete('preflight', self::PREFLIGHT);
        try {
            $finalizer->finalize($input, $selected, $state);
            self::fail('Finalization failure must propagate.');
        } catch (\RuntimeException $actual) {
            if ($invalid) {
                self::assertSame(
                    match ($index) {
                        0 => 'http-correlation-response-invalid',
                        1 => 'http-request-id-response-invalid',
                        default => 'http-cors-response-invalid',
                    },
                    $actual->getMessage(),
                );
            } else {
                self::assertSame($failure, $actual);
            }
        }
    }

    /** @return iterable<string, array{int, bool}> */
    public static function mutationFailures(): iterable
    {
        for ($index = 0; $index < 2 + \count(self::OWNED) + \count(self::PREFLIGHT) + 1; ++$index) {
            yield 'throw-' . $index => [$index, false];
            yield 'invalid-' . $index => [$index, true];
        }
    }

    #[DataProvider('kernelFailures')]
    public function testFinalizationFailureEscapesSelectedErrorBoundaryAndCompletesFatalUow(
        string $mode,
        int $index,
    ): void {
        $fixture = SystemEndpointRuntimeFixture::boot(
            $mode,
            fn (string $class): object => $this->createStub($class),
            [
                'problemDetails' => true,
                'reporter' => true,
                'http' => [
                    'cors' => [
                        'enabled' => true,
                        'allowed_origins' => [self::ORIGIN],
                        'allow_credentials' => true,
                    ],
                    'request_id' => ['enabled' => true, 'accept_from_upstream' => true],
                    'security_headers' => ['permissions_policy' => 'geolocation=()', 'csp' => "default-src 'none'"],
                ],
            ],
        );
        try {
            $failure = new \RuntimeException('synthetic-finalization-failure');
            $steps = self::steps(self::SIMPLE, 'Origin');
            [$input] = $this->mutationChain($steps, 200, $index, false, $failure);
            $terminal = $this->createMock(RequestHandlerInterface::class);
            $terminal->expects(self::once())->method('handle')->willReturn($input);
            $services = $fixture->container;
            $config = $services->get(ConfigRepositoryInterface::class)->get('http');
            $stack = $services->get(HttpMiddlewareStackBuilder::class)->build($config);
            $pipeline = new Pipeline(Pipeline::resolveServices($services, $stack), $terminal, false, [], false);
            $kernel = new HttpKernel(
                $fixture->runtime(),
                $services->get(Stopwatch::class),
                $pipeline,
                $services->get(HttpResponseFinalizer::class),
                $services->get(HttpRequestMetricsRecorder::class),
                $services->get(HttpAccessLogWriter::class),
                $services->get(HttpRequestSpanRecorder::class),
                $services->get(RequestIdPolicy::class),
                $services->get(CorsPolicy::class),
            );
            try {
                $kernel->handle($fixture->request('GET', '/resource', headers: [
                    'Origin' => [self::ORIGIN],
                    'X-Request-Id' => [self::REQUEST_ID],
                ]));
                self::fail('Finalization failure must not be rendered by the pipeline boundary.');
            } catch (\RuntimeException $actual) {
                self::assertSame($failure, $actual);
            }
            self::assertCount(1, $fixture->runtime()->begins);
            self::assertSame(
                [[$fixture->runtime()->begins[0], 'fatal_error', $failure]],
                $fixture->runtime()->completions
            );
            self::assertSame([], $fixture->reporter()->reports);
            self::assertSame([], $fixture->factories()->statuses);
            self::assertSame([], $services->get(ContextStore::class)->all());
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, int}> */
    public static function kernelFailures(): iterable
    {
        foreach (['source', 'compiled'] as $mode) {
            foreach (
                [
                    0 => 'correlation',
                    1 => 'request-id',
                    2 => 'removal',
                    8 => 'grant',
                    11 => 'vary',
                ] as $index => $boundary
            ) {
                yield $mode . '-' . $boundary => [$mode, $index];
            }
        }
    }

    /** @return list<array{string, string, ?string}> */
    private static function steps(array $grants, string $vary): array
    {
        $steps = [
            ['withHeader', 'X-Correlation-Id', self::CORRELATION],
            ['withHeader', 'X-Request-Id', self::REQUEST_ID],
        ];
        foreach (self::OWNED as $name) {
            $steps[] = ['withoutHeader', $name, null];
        }
        foreach ($grants as $name => $value) {
            $steps[] = ['withHeader', $name, $value];
        }
        $steps[] = ['withHeader', 'Vary', $vary];
        foreach (self::SECURITY as $name => $value) {
            $steps[] = ['withHeader', $name, $value];
        }

        return $steps;
    }

    /** @return array{ResponseInterface, ResponseInterface} */
    private function mutationChain(
        array $steps,
        int $status,
        ?int $failureIndex = null,
        bool $invalid = false,
        ?\RuntimeException $failure = null,
    ): array {
        $first = $current = $this->createMock(ResponseInterface::class);
        $remaining = self::OWNED;
        foreach ($steps as $index => [$method, $name, $value]) {
            $current->method('getStatusCode')->willReturn($status);
            $current->method('hasHeader')->willReturnCallback(
                static fn (string $header): bool => \in_array($header, $remaining, true),
            );
            $current->expects(self::never())->method('withAddedHeader');
            $current->expects(self::never())->method($method === 'withHeader' ? 'withoutHeader' : 'withHeader');
            $mutation = $current->expects(self::once())->method($method);
            if ($method === 'withoutHeader') {
                $mutation->with($name);
                $remaining = \array_values(\array_diff($remaining, [$name]));
            } else {
                $mutation->with($name, $value);
            }
            if ($index === $failureIndex) {
                if ($invalid) {
                    $wrong = $this->createMock(MessageInterface::class);
                    $wrong->expects(self::never())->method('withHeader');
                    $wrong->expects(self::never())->method('withoutHeader');
                    $mutation->willReturn($wrong);
                } else {
                    $mutation->willThrowException($failure);
                }

                return [$first, $current];
            }
            $next = $this->createMock(ResponseInterface::class);
            $mutation->willReturn($next);
            $current = $next;
        }
        foreach (['withHeader', 'withoutHeader', 'withAddedHeader'] as $method) {
            $current->expects(self::never())->method($method);
        }

        return [$first, $current];
    }

    /** @return array{HttpResponseFinalizer, ?string} */
    private function finalizer(bool $identities, bool $security, string $header = 'X-Correlation-Id'): array
    {
        $context = new ContextStore();
        $ids = $this->createStub(IdGeneratorInterface::class);
        $ids->method('generate')->willReturn(self::REQUEST_ID);
        $requestIds = new RequestIdPolicy($context, $context, $ids, $identities, 'X-Request-Id', false, 128);
        $correlation = $this->createStub(CorrelationIdProviderInterface::class);
        $correlation->method('correlationId')->willReturn(self::CORRELATION);
        $selected = $requestIds->initialize($this->createStub(ServerRequestInterface::class));

        return [
            new HttpResponseFinalizer(
                $correlation,
                $identities,
                $header,
                $requestIds,
                new SecurityHeadersPolicy(
                    $security,
                    'nosniff',
                    'deny',
                    'no-referrer',
                    'geolocation=()',
                    "default-src 'none'",
                ),
            ),
            $selected,
        ];
    }
}
