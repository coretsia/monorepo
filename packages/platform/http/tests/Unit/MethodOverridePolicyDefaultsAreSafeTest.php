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

namespace Coretsia\Platform\Http\Tests\Unit;

use Coretsia\Platform\Http\Exception\InvalidMethodOverrideException;
use Coretsia\Platform\Http\MethodOverride\MethodOverridePolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;

final class MethodOverridePolicyDefaultsAreSafeTest extends TestCase
{
    private const array DEFAULTS = [
        'enabled' => false,
        'allow_from_headers' => true,
        'allow_from_query' => false,
        'only_if_original_post' => true,
        'allowed_methods' => ['PUT', 'PATCH', 'DELETE'],
        'param_name' => '_method',
        'header_name' => 'X-Http-Method-Override',
    ];

    public function testCanonicalDefaultsAndImmutableConstructorContract(): void
    {
        $configuration = require \dirname(__DIR__, 2) . '/config/http.php';
        self::assertSame(self::DEFAULTS, $configuration['method_override']);

        $policy = self::policy($configuration['method_override']);
        self::assertFalse($policy->enabled());
        $reflection = new \ReflectionClass($policy);
        self::assertTrue($reflection->isFinal());
        self::assertTrue($reflection->isReadOnly());
        $constructor = $reflection->getConstructor();
        self::assertNotNull($constructor);
        $parameters = [];
        foreach ($constructor->getParameters() as $parameter) {
            self::assertFalse($parameter->isOptional());
            self::assertFalse($parameter->allowsNull());
            self::assertFalse($parameter->isDefaultValueAvailable());
            self::assertFalse($parameter->isVariadic());
            self::assertFalse($parameter->isPassedByReference());
            $parameters[$parameter->getName()] = (string) $parameter->getType();
        }
        self::assertSame([
            'enabled' => 'bool',
            'allowFromHeaders' => 'bool',
            'allowFromQuery' => 'bool',
            'onlyIfOriginalPost' => 'bool',
            'allowedMethods' => 'array',
            'paramName' => 'string',
            'headerName' => 'string',
        ], $parameters);

        $publicMethods = \array_map(
            static fn (\ReflectionMethod $method): string => $method->getName(),
            $reflection->getMethods(\ReflectionMethod::IS_PUBLIC),
        );
        \sort($publicMethods);
        self::assertSame(['__construct', 'enabled', 'resolve'], $publicMethods);
        self::assertSame('bool', (string) $reflection->getMethod('enabled')->getReturnType());
        self::assertSame('?string', (string) $reflection->getMethod('resolve')->getReturnType());
        $resolveParameters = $reflection->getMethod('resolve')->getParameters();
        self::assertCount(1, $resolveParameters);
        self::assertSame(ServerRequestInterface::class, (string) $resolveParameters[0]->getType());
    }

    #[DataProvider('inactivePolicies')]
    public function testDisabledPolicyOrBothDisabledSourcesDoNotInspectRequest(array $overrides): void
    {
        $request = $this->requestWithoutSourceReads();
        $request->expects(self::never())->method('getMethod');

        self::assertNull(self::policy($overrides)->resolve($request));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function inactivePolicies(): iterable
    {
        yield 'defaults' => [self::DEFAULTS];
        yield 'disabled-with-both-sources' => [['allow_from_query' => true]];
        yield 'enabled-with-no-sources' => [
            [
                'enabled' => true,
                'allow_from_headers' => false,
                'allow_from_query' => false,
            ],
        ];
    }

    #[DataProvider('invalidConfigurations')]
    public function testInvalidConfigurationFailsSafelyIndependentlyOfEnablement(
        array $overrides,
        string $reason,
    ): void {
        foreach ([false, true] as $enabled) {
            try {
                self::policy(['enabled' => $enabled, ...$overrides]);
            } catch (\InvalidArgumentException $exception) {
                self::assertSame(\InvalidArgumentException::class, $exception::class);
                self::assertSame($reason, $exception->getMessage());
                self::assertSame(0, $exception->getCode());
                self::assertNull($exception->getPrevious());

                continue;
            }

            self::fail('Invalid method override configuration must fail independently of enablement.');
        }
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidConfigurations(): iterable
    {
        foreach (
            [
                'associative' => ['method' => 'PUT'],
                'sparse' => [1 => 'PATCH'],
                'duplicate' => ['PUT', 'PUT'],
                'lowercase' => ['patch'],
                'unsupported' => ['GET'],
                'empty-token' => [''],
                'whitespace' => [' PUT'],
                'non-string' => [42],
                'nested' => [['DELETE']],
            ] as $name => $methods
        ) {
            yield 'methods-' . $name => [
                ['allowed_methods' => $methods],
                'http-method-override-allowed-methods-invalid',
            ];
        }
        foreach (
            [
                'empty' => '',
                'digit-first' => '1method',
                'hyphen-first' => '-method',
                'dot' => '_method.other',
                'space' => '_method other',
                'bracket' => '_method[]',
                'non-ascii' => "m\xC3\xA9thod",
                'control' => "_method\n",
                'too-long' => \str_repeat('a', 65),
            ] as $name => $value
        ) {
            yield 'param-' . $name => [
                ['param_name' => $value],
                'http-method-override-param-name-invalid',
            ];
        }
        foreach (
            [
                'empty' => '',
                'space' => 'X Method',
                'colon' => 'X:Method',
                'comma' => 'X,Method',
                'slash' => 'X/Method',
                'separator' => 'X(Method)',
                'non-ascii' => "X-\xC3\xA9",
                'control' => "X-Method\x7f",
                'newline' => "X-Method\n",
                'too-long' => \str_repeat('A', 129),
            ] as $name => $value
        ) {
            yield 'header-' . $name => [
                ['header_name' => $value],
                'http-method-override-header-name-invalid',
            ];
        }
    }

    public function testValidNameGrammarAndCustomSourceNamesAtBoundaries(): void
    {
        $headerName = "!#$%&'*+-.^_`|~0123456789AZaz";
        $maxHeader = \str_repeat('X', 128);
        $maxParam = '_' . \str_repeat('a', 61) . '-9';
        foreach ([['a', 'A'], ['_method-9', $headerName], [$maxParam, $maxHeader]] as [$param, $header]) {
            $policy = self::policy([
                'enabled' => true,
                'allow_from_query' => true,
                'param_name' => $param,
                'header_name' => $header,
            ]);
            $request = $this->sourceRequest('POST', ['pUt'], \rawurlencode($param) . '=PUT', $header);
            self::assertSame('PUT', $policy->resolve($request));
        }
    }

    #[DataProvider('ineligibleOriginalMethods')]
    public function testIneligibleOriginalMethodsDoNotReadEitherSource(string $method, bool $onlyPost): void
    {
        $request = $this->requestWithoutSourceReads();
        $request->expects(self::once())->method('getMethod')->willReturn($method);
        $policy = self::policy([
            'enabled' => true,
            'allow_from_query' => true,
            'only_if_original_post' => $onlyPost,
        ]);
        self::assertNull($policy->resolve($request));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function ineligibleOriginalMethods(): iterable
    {
        foreach (['GET', 'HEAD', 'OPTIONS', 'TRACE', 'CONNECT', 'post', 'patch', 'CUSTOM', ''] as $method) {
            foreach ([false, true] as $onlyPost) {
                yield ($method === '' ? 'empty' : $method) . '-' . ($onlyPost ? 'post-only' : 'expanded') => [
                    $method,
                    $onlyPost,
                ];
            }
        }
        foreach (['PUT', 'PATCH', 'DELETE'] as $method) {
            yield $method . '-post-only' => [$method, true];
        }
    }

    #[DataProvider('eligibleMethods')]
    public function testExpandedOriginalMethodEligibilityAndIdentityDecision(
        string $original,
        string $target,
        ?string $expected,
    ): void {
        $policy = self::policy(['enabled' => true, 'only_if_original_post' => false]);
        self::assertSame($expected, $policy->resolve($this->headerRequest($original, [$target])));
    }

    /** @return iterable<string, array{string, string, ?string}> */
    public static function eligibleMethods(): iterable
    {
        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $original) {
            foreach (['PUT', 'PATCH', 'DELETE'] as $target) {
                yield $original . '-' . $target => [
                    $original,
                    \strtolower($target),
                    $original === $target ? null : $target,
                ];
            }
        }
    }

    public function testDefaultHeaderSourceIgnoresQueryAndAbsentHeader(): void
    {
        $policy = self::policy(['enabled' => true]);
        self::assertNull($policy->resolve($this->headerRequest('POST', null)));
        self::assertSame('DELETE', $policy->resolve($this->headerRequest('POST', ['dElEtE'])));
    }

    /** @param list<string> $values */
    #[DataProvider('invalidHeaderValues')]
    public function testInvalidPresentHeaderValuesFailClosed(array $values): void
    {
        $this->expectException(InvalidMethodOverrideException::class);
        $this->expectExceptionMessage('CORETSIA_HTTP_METHOD_OVERRIDE_INVALID: http-method-override-invalid');
        self::policy(['enabled' => true])->resolve($this->headerRequest('POST', $values));
    }

    /** @return iterable<string, array{list<string>}> */
    public static function invalidHeaderValues(): iterable
    {
        yield 'present-without-values' => [[]];
        yield 'empty' => [['']];
        yield 'multiple-identical' => [['PUT', 'PUT']];
        yield 'multiple-different' => [['PUT', 'PATCH']];
        yield 'comma-separated' => [['PUT,PATCH']];
        yield 'trailing-comma' => [['PUT,']];
        yield 'leading-space' => [[' PUT']];
        yield 'trailing-space' => [['PUT ']];
        yield 'tab' => [["PU\tT"]];
        yield 'carriage-return' => [["PUT\r"]];
        yield 'line-feed' => [["PUT\n"]];
        yield 'nul' => [["PUT\0"]];
        yield 'del' => [["PUT\x7f"]];
        yield 'non-ascii' => [["P\xC3\x9CT"]];
        yield 'digit' => [['PUT1']];
        yield 'punctuation' => [['PUT-']];
        yield 'too-long' => [[\str_repeat('A', 17)]];
        yield 'unsupported' => [['GET']];
        yield 'post' => [['POST']];
    }

    public function testPresentHeaderWithNonStringValueIsRejected(): void
    {
        $request = $this->createMock(ServerRequestInterface::class);
        $request->expects(self::once())->method('getMethod')->willReturn('POST');
        $request->expects(self::once())->method('hasHeader')->with('X-Http-Method-Override')->willReturn(true);
        // Deliberately model a non-conforming PSR-7 implementation.
        $request->expects(self::once())->method('getHeader')->with('X-Http-Method-Override')->willReturn([42]);
        $request->expects(self::never())->method('getHeaderLine');

        $this->expectException(InvalidMethodOverrideException::class);
        self::policy(['enabled' => true])->resolve($request);
    }

    public function testConfiguredAllowlistAndEmptyListDenyUnselectedTargets(): void
    {
        $restricted = self::policy(['enabled' => true, 'allowed_methods' => ['PATCH']]);
        self::assertSame('PATCH', $restricted->resolve($this->headerRequest('POST', ['patch'])));
        foreach (
            [
                [['PATCH'], 'PUT'],
                [[], 'PATCH'],
                [[], 'DELETE'],
            ] as [$methods, $target]
        ) {
            $policy = self::policy(['enabled' => true, 'allowed_methods' => $methods]);
            self::assertNull($policy->resolve($this->headerRequest('POST', null)));
            try {
                $policy->resolve($this->headerRequest('POST', [$target]));
                self::fail('A target absent from the configured allowlist must be rejected.');
            } catch (InvalidMethodOverrideException $exception) {
                self::assertSame(InvalidMethodOverrideException::ERROR_CODE, $exception->errorCode());
                self::assertSame(InvalidMethodOverrideException::REASON_METHOD_OVERRIDE_INVALID, $exception->reason());
            }
        }
    }

    #[DataProvider('validQueries')]
    public function testQueryOnlyUsesOriginalEncodedUriAndIgnoresHeaderSource(
        string $query,
        ?string $expected,
    ): void {
        $policy = self::policy([
            'enabled' => true,
            'allow_from_headers' => false,
            'allow_from_query' => true,
        ]);
        self::assertSame($expected, $policy->resolve($this->queryRequest('POST', $query)));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function validQueries(): iterable
    {
        yield 'empty-query' => ['', null];
        yield 'absent' => ['other=PUT', null];
        yield 'mixed-case-value' => ['_method=pAtCh', 'PATCH'];
        yield 'encoded-name-value' => ['%5Fme%74hod=%70%75%74', 'PUT'];
        yield 'case-sensitive-name' => ['_METHOD=PATCH', null];
        yield 'decode-once' => ['%255Fmethod=DELETE', null];
        yield 'plus-in-unrelated-name' => ['_meth+od=PUT&_method=DELETE', 'DELETE'];
        yield 'unrelated-brackets' => ['other%5B%5D=%ZZ&_method=PUT', 'PUT'];
        yield 'unrelated-invalid-values' => ['other=%FF&second=%&_method=PATCH', 'PATCH'];
        yield 'unrelated-bare-key' => ['flag&_method=PUT', 'PUT'];
        yield 'unrelated-empty-value' => ['other=&_method=PUT', 'PUT'];
        yield 'unrelated-extra-equals' => ['other=a=b&_method=DELETE', 'DELETE'];
        yield 'empty-segments' => ['&&_method=PATCH&&', 'PATCH'];
        yield 'only-empty-segments' => ['&&', null];
        yield 'only-empty-segments-at-limit' => [\str_repeat('&', 1023), null];
        yield 'absent-at-byte-limit' => ['x=' . \str_repeat('a', 8190), null];
        yield 'no-semicolon-splitting' => ['other=1;_method=PATCH', null];
        yield 'byte-limit-inclusive' => ['_method=PUT&x=' . \str_repeat('a', 8192 - 14), 'PUT'];
        yield 'pair-limit-inclusive' => [\str_repeat('&', 1023) . '_method=PATCH', 'PATCH'];
    }

    #[DataProvider('invalidQueries')]
    public function testInvalidQuerySourceFailsClosed(string $query): void
    {
        $this->expectException(InvalidMethodOverrideException::class);
        $this->expectExceptionMessage('CORETSIA_HTTP_METHOD_OVERRIDE_INVALID: http-method-override-invalid');
        self::policy([
            'enabled' => true,
            'allow_from_headers' => false,
            'allow_from_query' => true,
        ])->resolve($this->queryRequest('POST', $query));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidQueries(): iterable
    {
        yield 'bare-override' => ['_method'];
        yield 'empty-override' => ['_method='];
        yield 'repeated-identical' => ['_method=PUT&_method=PUT'];
        yield 'repeated-conflicting' => ['_method=PUT&_method=PATCH'];
        yield 'repeated-encoded-alias' => ['%5fmethod=PUT&_method=PUT'];
        yield 'bracket' => ['_method[]=PUT'];
        yield 'encoded-bracket' => ['%5Fmethod%5B0%5D=PUT'];
        yield 'nested-bracket' => ['_method%5Ba%5D%5Bb%5D=PUT'];
        yield 'incomplete-bracket' => ['_method[=PUT'];
        yield 'incomplete-encoded-bracket' => ['%5Fmethod%5B=PUT'];
        yield 'incomplete-nested-bracket' => ['_method%5Ba%5D%5B=PUT'];
        yield 'incomplete-bracket-without-value' => ['_method['];
        yield 'incomplete-bracket-with-valid-override' => ['_method=PUT&_method%5B=PATCH'];
        yield 'bracket-with-valid-override' => ['_method=PUT&_method[]=PATCH'];
        yield 'malformed-name' => ['other%=x&_method=PUT'];
        yield 'malformed-name-hex' => ['%GG=1'];
        yield 'invalid-utf8-name' => ['%FF=1&_method=PUT'];
        yield 'malformed-value' => ['_method=%P1'];
        yield 'invalid-utf8-value' => ['_method=%FF'];
        yield 'double-encoded-value' => ['_method=%2550UT'];
        yield 'extra-equals' => ['_method=PUT=PATCH'];
        yield 'comma' => ['_method=PUT%2CPATCH'];
        yield 'plus' => ['_method=PUT+'];
        yield 'encoded-space' => ['_method=%20PUT'];
        yield 'encoded-control' => ['_method=PUT%00'];
        yield 'unsupported' => ['_method=GET'];
        yield 'byte-limit-exceeded' => ['_method=PUT&x=' . \str_repeat('a', 8193 - 14)];
        yield 'byte-limit-exceeded-without-override' => ['x=' . \str_repeat('a', 8191)];
        yield 'pair-limit-exceeded-by-empty-segment' => [\str_repeat('&', 1024) . '_method=PATCH'];
        yield 'pair-limit-exceeded-without-override' => [\str_repeat('&', 1024)];
    }

    #[DataProvider('invalidQueries')]
    public function testInvalidQuerySourceCannotBeIgnoredWhenHeaderIsValid(string $query): void
    {
        $policy = self::policy(['enabled' => true, 'allow_from_query' => true]);

        try {
            $policy->resolve($this->sourceRequest('POST', ['PUT'], $query));
            self::fail('An invalid query source must not be ignored in favor of a valid header.');
        } catch (InvalidMethodOverrideException $exception) {
            self::assertSame(InvalidMethodOverrideException::ERROR_CODE, $exception->errorCode());
            self::assertSame(InvalidMethodOverrideException::REASON_METHOD_OVERRIDE_INVALID, $exception->reason());
            self::assertSame(
                'CORETSIA_HTTP_METHOD_OVERRIDE_INVALID: http-method-override-invalid',
                $exception->getMessage(),
            );
            self::assertSame(0, $exception->getCode());
            self::assertNull($exception->getPrevious());
        }
    }

    public function testUriAuthorityCannotBeOverriddenByParsedQueryParameters(): void
    {
        $uri = $this->createStub(UriInterface::class);
        $uri->method('getQuery')->willReturn('%5Fmethod=PATCH');
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getMethod')->willReturn('POST');
        $request->method('getUri')->willReturn($uri);
        $request->method('getQueryParams')->willReturn(['_method' => 'DELETE']);
        $policy = self::policy([
            'enabled' => true,
            'allow_from_headers' => false,
            'allow_from_query' => true,
        ]);
        self::assertSame('PATCH', $policy->resolve($request));

        $emptyUri = $this->createStub(UriInterface::class);
        $emptyUri->method('getQuery')->willReturn('');
        $parsedOnly = $this->createStub(ServerRequestInterface::class);
        $parsedOnly->method('getMethod')->willReturn('POST');
        $parsedOnly->method('getUri')->willReturn($emptyUri);
        $parsedOnly->method('getQueryParams')->willReturn(['_method' => 'PUT']);
        self::assertNull($policy->resolve($parsedOnly));
    }

    public function testBothSourcesAgreeOrFailWithoutImplicitPrecedence(): void
    {
        $policy = self::policy(['enabled' => true, 'allow_from_query' => true]);
        self::assertSame('PATCH', $policy->resolve($this->sourceRequest('POST', ['patch'], '_method=PATCH')));
        self::assertSame('PUT', $policy->resolve($this->sourceRequest('POST', null, '_method=PUT')));
        self::assertSame('DELETE', $policy->resolve($this->sourceRequest('POST', ['DELETE'], 'other=PUT')));
        self::assertNull($policy->resolve($this->sourceRequest('POST', null, '')));

        foreach (['', '&&', \str_repeat('&', 1023)] as $query) {
            self::assertSame('PATCH', $policy->resolve($this->sourceRequest('POST', ['pAtCh'], $query)));
            self::assertNull($policy->resolve($this->sourceRequest('POST', null, $query)));
        }

        $expanded = self::policy([
            'enabled' => true,
            'allow_from_query' => true,
            'only_if_original_post' => false,
        ]);
        self::assertNull($expanded->resolve($this->sourceRequest('PUT', ['put'], '_method=PUT')));

        $this->expectException(InvalidMethodOverrideException::class);
        $policy->resolve($this->sourceRequest('POST', ['PUT'], '_method=PATCH'));
    }

    private static function policy(array $overrides = []): MethodOverridePolicy
    {
        $config = [...self::DEFAULTS, ...$overrides];

        return new MethodOverridePolicy(
            $config['enabled'],
            $config['allow_from_headers'],
            $config['allow_from_query'],
            $config['only_if_original_post'],
            $config['allowed_methods'],
            $config['param_name'],
            $config['header_name'],
        );
    }

    private function requestWithoutSourceReads(): ServerRequestInterface&MockObject
    {
        $request = $this->createMock(ServerRequestInterface::class);
        foreach (
            [
                'hasHeader',
                'getHeader',
                'getHeaderLine',
                'getHeaders',
                'getUri',
                'getQueryParams',
                'getBody',
                'getParsedBody',
                'withMethod',
            ] as $operation
        ) {
            $request->expects(self::never())->method($operation);
        }

        return $request;
    }

    /** @param list<string>|null $values */
    private function headerRequest(string $method, ?array $values): ServerRequestInterface
    {
        $request = $this->createMock(ServerRequestInterface::class);
        $request->expects(self::once())->method('getMethod')->willReturn($method);
        $request->expects(self::once())->method('hasHeader')->with('X-Http-Method-Override')->willReturn(
            $values !== null,
        );
        $request->expects($values === null ? self::never() : self::once())
            ->method('getHeader')->with('X-Http-Method-Override')->willReturn($values ?? []);
        foreach (
            [
                'getHeaderLine',
                'getHeaders',
                'getUri',
                'getQueryParams',
                'getBody',
                'getParsedBody',
                'withMethod',
            ] as $operation
        ) {
            $request->expects(self::never())->method($operation);
        }

        return $request;
    }

    private function queryRequest(string $method, string $query): ServerRequestInterface
    {
        $uri = $this->createMock(UriInterface::class);
        $uri->expects(self::once())->method('getQuery')->willReturn($query);
        $request = $this->createMock(ServerRequestInterface::class);
        $request->expects(self::once())->method('getMethod')->willReturn($method);
        $request->expects(self::once())->method('getUri')->willReturn($uri);
        foreach (
            [
                'hasHeader',
                'getHeader',
                'getHeaderLine',
                'getHeaders',
                'getQueryParams',
                'getBody',
                'getParsedBody',
                'withMethod',
            ] as $operation
        ) {
            $request->expects(self::never())->method($operation);
        }

        return $request;
    }

    /** @param list<string>|null $values */
    private function sourceRequest(
        string $method,
        ?array $values,
        string $query,
        string $header = 'X-Http-Method-Override',
    ): ServerRequestInterface {
        $uri = $this->createStub(UriInterface::class);
        $uri->method('getQuery')->willReturn($query);
        $request = $this->createMock(ServerRequestInterface::class);
        $request->expects(self::once())->method('getMethod')->willReturn($method);
        $request->expects(self::once())->method('hasHeader')->with($header)->willReturn($values !== null);
        $request->expects($values === null ? self::never() : self::once())
            ->method('getHeader')->with($header)->willReturn($values ?? []);
        $request->expects(self::once())->method('getUri')->willReturn($uri);
        foreach (
            [
                'getHeaderLine',
                'getHeaders',
                'getQueryParams',
                'getBody',
                'getParsedBody',
                'withMethod',
            ] as $operation
        ) {
            $request->expects(self::never())->method($operation);
        }

        return $request;
    }
}
