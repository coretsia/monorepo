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

use Coretsia\Platform\Http\Cors\CorsPolicy;
use Coretsia\Platform\Http\Host\TrustedHostPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

final class CorsPolicyValidationTest extends TestCase
{
    private const string ORIGIN = 'https://client.example.test';
    private const array METHODS = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];

    public function testCanonicalDefaultsConstructImmutableDisabledPolicy(): void
    {
        $configuration = require \dirname(__DIR__, 2) . '/config/http.php';
        $defaults = $configuration['cors'];
        self::assertSame([
            'enabled' => false,
            'allowed_origins' => [],
            'allowed_methods' => self::METHODS,
            'allowed_headers' => [],
            'exposed_headers' => ['X-Correlation-Id', 'X-Request-Id'],
            'allow_credentials' => false,
            'max_age' => 600,
        ], $defaults);

        $policy = new CorsPolicy(
            $defaults['enabled'],
            $defaults['allowed_origins'],
            $defaults['allowed_methods'],
            $defaults['allowed_headers'],
            $defaults['exposed_headers'],
            $defaults['allow_credentials'],
            $defaults['max_age'],
        );
        $reflection = new \ReflectionClass($policy);
        self::assertTrue($reflection->isFinal());
        self::assertTrue($reflection->isReadOnly());
        self::assertFalse($policy->enabled());
        $request = $this->createMock(ServerRequestInterface::class);
        $request->expects(self::never())->method('getHeader');
        $request->expects(self::never())->method('getMethod');
        self::assertNull($policy->operation($request));

        $enabled = new CorsPolicy(
            true,
            $defaults['allowed_origins'],
            $defaults['allowed_methods'],
            $defaults['allowed_headers'],
            $defaults['exposed_headers'],
            $defaults['allow_credentials'],
            $defaults['max_age'],
        );
        self::assertTrue($enabled->enabled());
        self::assertNull($this->decision($enabled, 'GET', [self::ORIGIN]));
        $admitting = new CorsPolicy(
            true,
            [self::ORIGIN],
            $defaults['allowed_methods'],
            $defaults['allowed_headers'],
            $defaults['exposed_headers'],
            $defaults['allow_credentials'],
            $defaults['max_age'],
        );
        foreach (self::METHODS as $method) {
            self::assertSame([
                'Access-Control-Allow-Origin' => self::ORIGIN,
                'Access-Control-Expose-Headers' => 'x-correlation-id, x-request-id',
            ], $this->decision($admitting, $method, [self::ORIGIN]));
        }
        self::assertSame([
            'Access-Control-Allow-Origin' => self::ORIGIN,
            'Access-Control-Allow-Methods' => 'POST',
            'Access-Control-Max-Age' => '600',
        ], $this->decision($admitting, 'OPTIONS', [self::ORIGIN], ['POST']));
        self::assertNull($this->decision($admitting, 'OPTIONS', [self::ORIGIN], ['POST'], ['Content-Type']));
    }

    /** @param array<string, mixed> $overrides */
    #[DataProvider('invalidConfigurations')]
    public function testInvalidConfigurationFailsWithExactSafeReasonInBothModes(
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

            self::fail('Invalid CORS configuration must fail independently of enablement.');
        }
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidConfigurations(): iterable
    {
        foreach (self::invalidOrigins() as $case => [$origin]) {
            yield 'origin-' . $case => [['allowedOrigins' => [$origin]], 'http-cors-allowed-origins-invalid'];
        }

        yield 'duplicate-origin' => [
            ['allowedOrigins' => [self::ORIGIN, self::ORIGIN]],
            'http-cors-allowed-origins-invalid',
        ];
        yield 'wildcard-with-explicit-origin' => [
            ['allowedOrigins' => ['*', self::ORIGIN]],
            'http-cors-allowed-origins-invalid',
        ];
        yield 'wildcard-with-null-origin' => [
            ['allowedOrigins' => ['null', '*']],
            'http-cors-allowed-origins-invalid',
        ];
        yield 'duplicate-wildcard' => [
            ['allowedOrigins' => ['*', '*']],
            'http-cors-allowed-origins-invalid',
        ];
        yield 'wildcard-with-credentials' => [
            ['allowedOrigins' => ['*'], 'allowCredentials' => true],
            'http-cors-credentials-invalid',
        ];
        yield 'too-many-origins' => [
            ['allowedOrigins' => self::origins(65)],
            'http-cors-allowed-origins-invalid',
        ];
        yield 'too-many-methods' => [
            ['allowedMethods' => [...self::METHODS, 'TRACE']],
            'http-cors-allowed-methods-invalid',
        ];
        yield 'duplicate-method' => [['allowedMethods' => ['GET', 'GET']], 'http-cors-allowed-methods-invalid'];
        foreach (['get', 'Get', 'TRACE', 'CONNECT', ' POST', 'POST ', '', "GET\0", 'GET,POST'] as $index => $method) {
            yield 'invalid-method-' . $index => [['allowedMethods' => [$method]], 'http-cors-allowed-methods-invalid'];
        }

        foreach (
            [
                'allowedOrigins' => 'http-cors-allowed-origins-invalid',
                'allowedMethods' => 'http-cors-allowed-methods-invalid',
                'allowedHeaders' => 'http-cors-allowed-headers-invalid',
                'exposedHeaders' => 'http-cors-exposed-headers-invalid',
            ] as $key => $reason
        ) {
            $validValue = match ($key) {
                'allowedOrigins' => self::ORIGIN,
                'allowedMethods' => 'GET',
                'allowedHeaders', 'exposedHeaders' => 'X-Private',
            };
            yield $key . '-non-list' => [[$key => ['private-key' => $validValue]], $reason];
            yield $key . '-sparse-list' => [[$key => [1 => $validValue]], $reason];
            foreach ([42, true, null, ['private-value']] as $index => $value) {
                yield $key . '-non-string-' . $index => [[$key => [$value]], $reason];
            }
        }

        foreach (
            [
                'allowedHeaders' => 'http-cors-allowed-headers-invalid',
                'exposedHeaders' => 'http-cors-exposed-headers-invalid',
            ] as $key => $reason
        ) {
            yield $key . '-too-many' => [[$key => self::headerNames(65)], $reason];
            yield $key . '-overlong' => [[$key => [\str_repeat('x', 129)]], $reason];
            yield $key . '-duplicate' => [[$key => ['X-Private', 'x-private']], $reason];
            $invalidNames = [
                '*',
                '',
                ' X-Private',
                'X-Private ',
                'X Private',
                'x:y',
                'x,y',
                "x\tY",
                "x\r\nY",
                "x\0",
                "x\x7f",
                'x-é',
            ];
            foreach ($invalidNames as $index => $name) {
                yield $key . '-invalid-' . $index => [[$key => [$name]], $reason];
            }
        }
        yield 'exposed-set-cookie' => [['exposedHeaders' => ['Set-Cookie']], 'http-cors-exposed-headers-invalid'];
        yield 'exposed-set-cookie2' => [['exposedHeaders' => ['SET-COOKIE2']], 'http-cors-exposed-headers-invalid'];
        yield 'negative-max-age' => [['maxAge' => -1], 'http-cors-max-age-invalid'];
        yield 'overlong-max-age' => [['maxAge' => 86401], 'http-cors-max-age-invalid'];
    }

    /** @return iterable<string, array{string}> */
    public static function invalidOrigins(): iterable
    {
        yield 'empty' => [''];
        yield 'scheme-missing' => ['client.example.test'];
        yield 'unsupported-scheme' => ['ftp://client.example.test'];
        yield 'uppercase-scheme' => ['HTTPS://client.example.test'];
        yield 'empty-authority' => ['https://'];
        yield 'userinfo' => ['https://private-user@client.example.test'];
        yield 'path' => ['https://client.example.test/private-path'];
        yield 'trailing-slash' => ['https://client.example.test/'];
        yield 'query' => ['https://client.example.test?private=value'];
        yield 'fragment' => ['https://client.example.test#private'];
        yield 'leading-space' => [' https://client.example.test'];
        yield 'trailing-space' => ['https://client.example.test '];
        yield 'inner-space' => ['https://client .example.test'];
        yield 'tab' => ["https://client\t.example.test"];
        yield 'newline' => ["https://client.example.test\r\n"];
        yield 'nul' => ["https://client.example.test\0"];
        yield 'delete' => ["https://client.example.test\x7f"];
        yield 'uppercase-authority' => ['https://CLIENT.example.test'];
        yield 'trailing-dot' => ['https://client.example.test.'];
        yield 'leading-dot' => ['https://.example.test'];
        yield 'empty-label' => ['https://client..example.test'];
        yield 'invalid-label' => ['https://-client.example.test'];
        yield 'long-label' => ['https://' . \str_repeat('a', 64) . '.test'];
        yield 'non-ascii' => ['https://café.example.test'];
        yield 'encoded-authority' => ['https://%63lient.example.test'];
        yield 'wildcard-subdomain' => ['https://*.example.test'];
        yield 'comma-separated' => [self::ORIGIN . ',https://other.example.test'];
        yield 'port-zero' => ['https://client.example.test:0'];
        yield 'port-overflow' => ['https://client.example.test:65536'];
        yield 'port-leading-zero' => ['https://client.example.test:08443'];
        yield 'default-http-port' => ['http://client.example.test:80'];
        yield 'default-https-port' => ['https://client.example.test:443'];
        yield 'default-ipv4-port' => ['http://192.0.2.1:80'];
        yield 'default-ipv6-port' => ['https://[2001:db8::1]:443'];
        yield 'ipv4-leading-zero' => ['https://192.000.2.1'];
        yield 'ipv4-incomplete' => ['https://192.0.2'];
        yield 'ipv4-out-of-range' => ['https://192.0.2.256'];
        yield 'ipv6-unbracketed' => ['https://2001:db8::1'];
        yield 'ipv6-uncompressed' => ['https://[2001:0db8:0:0:0:0:0:1]'];
        yield 'ipv6-uppercase' => ['https://[2001:DB8::1]'];
        yield 'ipv6-malformed' => ['https://[2001:db8:::1]'];
        yield 'ipv6-zone' => ['https://[fe80::1%25eth0]'];
        yield 'origin-over-limit' => ['https://' . self::longAuthority() . 'a'];
        yield 'opaque-origin-case' => ['NULL'];
    }

    #[DataProvider('invalidOrigins')]
    public function testMalformedOriginsAreBlockedEvenByWildcardPolicy(string $origin): void
    {
        $policy = self::policy(['allowedOrigins' => ['*']]);
        self::assertNull($this->decision($policy, 'GET', [$origin]));
        self::assertNull($this->decision($policy, 'OPTIONS', [$origin], ['GET']));
    }

    #[DataProvider('canonicalOrigins')]
    public function testExactCanonicalOriginAdmission(string $origin, string $other): void
    {
        $policy = self::policy(['allowedOrigins' => [$origin]]);
        self::assertSame(['Access-Control-Allow-Origin' => $origin], $this->decision($policy, 'GET', [$origin]));
        self::assertSame([
            'Access-Control-Allow-Origin' => $origin,
            'Access-Control-Allow-Methods' => 'POST',
            'Access-Control-Max-Age' => '600',
        ], $this->decision($policy, 'OPTIONS', [$origin], ['POST']));
        self::assertNull($this->decision($policy, 'GET', [$other]));
        self::assertNull($this->decision($policy, 'OPTIONS', [$other], ['POST']));
    }

    /** @return iterable<string, array{string, string}> */
    public static function canonicalOrigins(): iterable
    {
        yield 'http' => ['http://client.example.test', self::ORIGIN];
        yield 'https' => [self::ORIGIN, 'https://sub.client.example.test'];
        yield 'ipv4' => ['http://192.0.2.1', 'http://192.0.2.2'];
        yield 'ipv6' => ['https://[2001:db8::1]', 'https://[2001:db8::2]'];
        yield 'http-port' => ['http://client.example.test:443', 'http://client.example.test'];
        yield 'https-port' => ['https://client.example.test:8443', 'https://client.example.test:8444'];
        yield 'ipv4-port' => ['https://192.0.2.1:80', 'https://192.0.2.1'];
        yield 'ipv6-port' => ['http://[2001:db8::1]:65535', 'http://[2001:db8::1]:65534'];
    }

    #[DataProvider('authorityCases')]
    public function testOriginAuthorityValidationMatchesTrustedHostPolicy(string $authority, bool $valid): void
    {
        try {
            $hosts = new TrustedHostPolicy([$authority]);
            self::assertTrue($hosts->allows($authority));
            $accepted = true;
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('http-hosts-allowed-invalid', $exception->getMessage());
            $accepted = false;
        }
        self::assertSame($valid, $accepted);

        $origin = 'https://' . $authority;
        if ($valid) {
            $policy = self::policy(['allowedOrigins' => [$origin]]);
            self::assertSame(['Access-Control-Allow-Origin' => $origin], $this->decision($policy, 'GET', [$origin]));

            return;
        }

        try {
            self::policy(['allowedOrigins' => [$origin]]);
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('http-cors-allowed-origins-invalid', $exception->getMessage());

            return;
        }

        self::fail('CORS must reject noncanonical TrustedHostPolicy authorities.');
    }

    /** @return iterable<string, array{string, bool}> */
    public static function authorityCases(): iterable
    {
        yield 'domain' => ['a-b.example.test', true];
        yield 'ipv4' => ['192.0.2.10', true];
        yield 'ipv6' => ['[2001:db8::1]', true];
        yield 'port-minimum' => ['client.example.test:1', true];
        yield 'port-maximum' => ['[2001:db8::1]:65535', true];
        yield 'maximum-authority' => [self::longAuthority(), true];
        yield 'overlong-authority' => [self::longAuthority() . 'a', false];
        yield 'uppercase' => ['CLIENT.example.test', false];
        yield 'leading-zero-ipv4' => ['192.000.2.1', false];
        yield 'noncanonical-ipv6' => ['[2001:0db8::1]', false];
        yield 'unbracketed-ipv6' => ['2001:db8::1', false];
        yield 'leading-zero-port' => ['client.example.test:01', false];
        yield 'out-of-range-port' => ['client.example.test:65536', false];
        yield 'trailing-dot' => ['client.example.test.', false];
        yield 'underscore' => ['client_name.example.test', false];
        yield 'empty-label' => ['client..example.test', false];
    }

    public function testNullOriginRequiresExplicitAdmissionAndWildcardNeverAuthorizesIt(): void
    {
        $explicit = self::policy(['allowedOrigins' => ['null'], 'allowCredentials' => true]);
        self::assertSame([
            'Access-Control-Allow-Origin' => 'null',
            'Access-Control-Allow-Credentials' => 'true',
        ], $this->decision($explicit, 'GET', ['null']));
        self::assertSame([
            'Access-Control-Allow-Origin' => 'null',
            'Access-Control-Allow-Credentials' => 'true',
            'Access-Control-Allow-Methods' => 'GET',
            'Access-Control-Max-Age' => '600',
        ], $this->decision($explicit, 'OPTIONS', ['null'], ['GET']));
        self::assertNull($this->decision($explicit, 'GET', [self::ORIGIN]));

        $wildcard = self::policy(['allowedOrigins' => ['*']]);
        self::assertSame(['Access-Control-Allow-Origin' => '*'], $this->decision($wildcard, 'GET', [self::ORIGIN]));
        self::assertSame([
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET',
            'Access-Control-Max-Age' => '600',
        ], $this->decision($wildcard, 'OPTIONS', [self::ORIGIN], ['GET']));
        foreach ([$wildcard, self::policy(), self::policy(['allowedOrigins' => []])] as $policy) {
            self::assertNull($this->decision($policy, 'GET', ['null']));
            self::assertNull($this->decision($policy, 'OPTIONS', ['null'], ['GET']));
        }
        self::assertNull($this->decision($wildcard, 'GET', ['*']));
    }

    public function testEmptyOriginAndMethodListsDenyBothOperations(): void
    {
        foreach ([['allowedOrigins' => []], ['allowedMethods' => []]] as $overrides) {
            $policy = self::policy($overrides);
            self::assertNull($this->decision($policy, 'GET', [self::ORIGIN]));
            self::assertNull($this->decision($policy, 'OPTIONS', [self::ORIGIN], ['GET']));
        }
    }

    #[DataProvider('methodCases')]
    public function testOnlyCanonicalConfiguredMethodsAreAdmitted(string $method, bool $allowed): void
    {
        $policy = self::policy();
        self::assertSame(
            $allowed ? ['Access-Control-Allow-Origin' => self::ORIGIN] : null,
            $this->decision($policy, $method, [self::ORIGIN]),
        );
        self::assertSame(
            $allowed ? [
                'Access-Control-Allow-Origin' => self::ORIGIN,
                'Access-Control-Allow-Methods' => $method,
                'Access-Control-Max-Age' => '600',
            ] : null,
            $this->decision($policy, 'OPTIONS', [self::ORIGIN], [$method]),
        );
    }

    /** @return iterable<string, array{string, bool}> */
    public static function methodCases(): iterable
    {
        foreach (self::METHODS as $method) {
            yield $method => [$method, true];
            yield \strtolower($method) => [\strtolower($method), false];
        }
        yield 'mixed-case' => ['Post', false];
        yield 'trace' => ['TRACE', false];
        yield 'connect' => ['CONNECT', false];
        yield 'private-method' => ['PRIVATE', false];
        yield 'empty' => ['', false];
        yield 'whitespace' => [' POST ', false];
        yield 'comma' => ['GET,POST', false];
        yield 'control' => ["GET\r\n", false];
    }

    public function testConfiguredCardinalityAndByteBoundariesAreAdmitted(): void
    {
        $origins = self::origins(63);
        $longOrigin = 'https://' . self::longAuthority();
        self::assertSame(261, \strlen($longOrigin));
        $origins[] = $longOrigin;
        $headers = self::headerNames(63);
        $longHeader = \str_repeat('x', 128);
        $headers[] = $longHeader;
        $policy = self::policy([
            'allowedOrigins' => $origins,
            'allowedHeaders' => $headers,
            'exposedHeaders' => $headers,
        ]);
        self::assertCount(64, $origins);
        self::assertCount(64, $headers);
        self::assertSame(128, \strlen($longHeader));
        $sorted = $headers;
        \sort($sorted, \SORT_STRING);
        $expected = \implode(', ', $sorted);
        foreach ($origins as $origin) {
            self::assertSame([
                'Access-Control-Allow-Origin' => $origin,
                'Access-Control-Expose-Headers' => $expected,
            ], $this->decision($policy, 'GET', [$origin]));
        }
        self::assertSame([
            'Access-Control-Allow-Origin' => $longOrigin,
            'Access-Control-Allow-Methods' => 'POST',
            'Access-Control-Allow-Headers' => $expected,
            'Access-Control-Max-Age' => '600',
        ], $this->decision($policy, 'OPTIONS', [$longOrigin], ['POST'], $headers));
    }

    public function testMaxAgeBoundaryValuesAreRenderedExactly(): void
    {
        foreach ([0, 86400] as $age) {
            $policy = self::policy(['maxAge' => $age]);
            self::assertSame([
                'Access-Control-Allow-Origin' => self::ORIGIN,
                'Access-Control-Allow-Methods' => 'GET',
                'Access-Control-Max-Age' => (string) $age,
            ], $this->decision($policy, 'OPTIONS', [self::ORIGIN], ['GET']));
        }
    }

    public function testOperationClassificationUsesExactMethodAndHeaderPresence(): void
    {
        $policy = self::policy();
        $request = $this->createMock(ServerRequestInterface::class);
        $request->expects(self::once())->method('getHeader')->with('Origin')->willReturn([]);
        $request->expects(self::never())->method('getMethod');
        self::assertNull($policy->operation($request));
        self::assertNull($policy->operation($this->request('OPTIONS', [], ['GET'])));
        self::assertNull($policy->operation($this->request('GET', [], [], [], [
            'host' => ['client.example.test'],
            'forwarded' => ['host=client.example.test;proto=https'],
            'x-forwarded-host' => ['client.example.test'],
        ])));
        self::assertSame('simple', $policy->operation($this->request('OPTIONS', [self::ORIGIN])));
        self::assertSame('simple', $policy->operation($this->request('options', [self::ORIGIN], ['GET'])));
        self::assertSame('simple', $policy->operation($this->request('GET', [self::ORIGIN], ['POST'])));
        self::assertSame('preflight', $policy->operation($this->request('OPTIONS', [self::ORIGIN], ['POST'])));
        self::assertSame('preflight', $policy->operation($this->request('OPTIONS', [''], [''])));
        self::assertSame('simple', $policy->operation($this->request('GET', [''])));
    }

    /** @param list<mixed> $origins */
    #[DataProvider('invalidOriginValues')]
    public function testInvalidOriginFieldValuesFailClosed(array $origins): void
    {
        $policy = self::policy(['allowedOrigins' => ['*']]);
        self::assertNull($this->decision($policy, 'GET', $origins));
        self::assertNull($this->decision($policy, 'OPTIONS', $origins, ['GET']));
    }

    /** @return iterable<string, array{list<mixed>}> */
    public static function invalidOriginValues(): iterable
    {
        yield 'multiple-identical' => [[self::ORIGIN, self::ORIGIN]];
        yield 'multiple-distinct' => [[self::ORIGIN, 'https://other.example.test']];
        yield 'multiple-with-empty' => [[self::ORIGIN, '']];
        yield 'wildcard-request' => [['*']];
        yield 'comma-list' => [[self::ORIGIN . ', https://other.example.test']];
        yield 'non-string' => [[42]];
    }

    /** @param list<mixed> $methods */
    #[DataProvider('invalidRequestedMethods')]
    public function testMalformedRequestedMethodFieldValuesFailClosed(array $methods): void
    {
        self::assertNull($this->decision(self::policy(), 'OPTIONS', [self::ORIGIN], $methods));
    }

    /** @return iterable<string, array{list<mixed>}> */
    public static function invalidRequestedMethods(): iterable
    {
        yield 'multiple-identical' => [['GET', 'GET']];
        yield 'multiple-distinct' => [['GET', 'POST']];
        yield 'multiple-with-empty' => [['GET', '']];
        yield 'comma-list' => [['GET, POST']];
        yield 'empty' => [['']];
        yield 'lowercase' => [['get']];
        yield 'whitespace' => [[' GET']];
        yield 'control' => [["GET\0"]];
        yield 'non-string' => [[42]];
    }

    public function testRequestedHeadersAreDeduplicatedAndSortedAcrossFieldValues(): void
    {
        $token = "!#$%&'*+-.^_`|~0123456789AZ";
        $policy = self::policy([
            'allowedHeaders' => ['X-Zeta', $token, 'Content-Type', 'Authorization', 'X-Alpha'],
            'exposedHeaders' => ['X-Zeta', $token, 'X-Alpha'],
            'allowCredentials' => true,
        ]);
        $normalizedToken = \strtolower($token);
        self::assertSame(
            [
            'Access-Control-Allow-Origin' => self::ORIGIN,
            'Access-Control-Allow-Credentials' => 'true',
            'Access-Control-Allow-Methods' => 'POST',
            'Access-Control-Allow-Headers' => $normalizedToken . ', authorization, content-type, x-alpha, x-zeta',
            'Access-Control-Max-Age' => '600',
        ],
            $this->decision($policy, 'OPTIONS', [self::ORIGIN], ['POST'], [
                " X-ZETA\t, Content-Type , x-alpha",
                'authorization, X-ALPHA',
                $token,
            ])
        );
        self::assertSame([
            'Access-Control-Allow-Origin' => self::ORIGIN,
            'Access-Control-Allow-Credentials' => 'true',
            'Access-Control-Expose-Headers' => $normalizedToken . ', x-alpha, x-zeta',
        ], $this->decision($policy, 'POST', [self::ORIGIN]));
        self::assertSame([
            'Access-Control-Allow-Origin' => self::ORIGIN,
            'Access-Control-Allow-Credentials' => 'true',
            'Access-Control-Allow-Methods' => 'POST',
            'Access-Control-Max-Age' => '600',
        ], $this->decision($policy, 'OPTIONS', [self::ORIGIN], ['POST']));
    }

    /** @param list<mixed> $headers */
    #[DataProvider('invalidRequestedHeaders')]
    public function testMalformedRequestedHeaderListsFailClosed(array $headers): void
    {
        $policy = self::policy(['allowedHeaders' => ['X-A', 'X-B']]);
        self::assertNull($this->decision($policy, 'OPTIONS', [self::ORIGIN], ['POST'], $headers));
    }

    /** @return iterable<string, array{list<mixed>}> */
    public static function invalidRequestedHeaders(): iterable
    {
        yield 'empty-field' => [['']];
        yield 'only-ows' => [[" \t"]];
        yield 'leading-empty' => [[',x-a']];
        yield 'consecutive-empty' => [['x-a,,x-b']];
        yield 'trailing-empty' => [['x-a,']];
        yield 'empty-between-fields' => [['x-a', '', 'x-b']];
        yield 'comma-across-fields' => [['x-a,', 'x-b']];
        yield 'wildcard' => [['*']];
        yield 'inner-space' => [['x- a']];
        yield 'colon' => [['x:a']];
        yield 'newline' => [["x-a\r\n"]];
        yield 'vertical-tab' => [["\vx-a"]];
        yield 'nul' => [["x-a\0"]];
        yield 'non-ascii' => [['x-é']];
        yield 'non-string' => [[42]];
        yield 'overlong-token' => [[\str_repeat('x', 129)]];
    }

    public function testRequestedHeaderCountLimitIsAppliedBeforeDeduplication(): void
    {
        $policy = self::policy(['allowedHeaders' => ['X-A']]);
        $first = \implode(',', \array_fill(0, 32, 'X-A'));
        $second = \implode(',', \array_fill(0, 32, 'x-a'));
        self::assertSame([
            'Access-Control-Allow-Origin' => self::ORIGIN,
            'Access-Control-Allow-Methods' => 'POST',
            'Access-Control-Allow-Headers' => 'x-a',
            'Access-Control-Max-Age' => '600',
        ], $this->decision($policy, 'OPTIONS', [self::ORIGIN], ['POST'], [$first, $second]));
        self::assertNull($this->decision($policy, 'OPTIONS', [self::ORIGIN], ['POST'], [$first, $second, 'x-a']));
    }

    public function testRequestedHeaderAggregateByteLimitIncludesFieldSeparatorsAndOws(): void
    {
        $policy = self::policy(['allowedHeaders' => ['X-A', 'X-B']]);
        $first = 'x-a' . \str_repeat(' ', 4093);
        $second = \str_repeat("\t", 4092) . 'x-b';
        self::assertSame(8192, \strlen($first) + 1 + \strlen($second));
        $expected = [
            'Access-Control-Allow-Origin' => self::ORIGIN,
            'Access-Control-Allow-Methods' => 'POST',
            'Access-Control-Allow-Headers' => 'x-a, x-b',
            'Access-Control-Max-Age' => '600',
        ];
        self::assertSame($expected, $this->decision($policy, 'OPTIONS', [self::ORIGIN], ['POST'], [$first, $second]));
        self::assertSame(
            $expected,
            $this->decision($policy, 'OPTIONS', [self::ORIGIN], ['POST'], [$first . ',' . $second]),
        );
        self::assertNull($this->decision($policy, 'OPTIONS', [self::ORIGIN], ['POST'], [$first, $second . ' ']));
        self::assertNull($this->decision($policy, 'OPTIONS', [self::ORIGIN], ['POST'], [$first . ',' . $second . ' ']));
    }

    public function testDisallowedMethodsAndHeadersAreBlocked(): void
    {
        $policy = self::policy(['allowedMethods' => ['GET'], 'allowedHeaders' => ['X-A']]);
        self::assertNull($this->decision($policy, 'POST', [self::ORIGIN]));
        self::assertNull($this->decision($policy, 'OPTIONS', [self::ORIGIN], ['POST']));
        self::assertNull($this->decision($policy, 'OPTIONS', [self::ORIGIN], ['GET'], ['x-a, x-private']));
        self::assertSame([
            'Access-Control-Allow-Origin' => self::ORIGIN,
            'Access-Control-Allow-Methods' => 'GET',
            'Access-Control-Allow-Headers' => 'x-a',
            'Access-Control-Max-Age' => '600',
        ], $this->decision($policy, 'OPTIONS', [self::ORIGIN], ['GET'], ['X-A']));
    }

    #[DataProvider('safelistedHeaderNames')]
    public function testFetchSafelistedHeadersRequireExplicitConfiguredMembership(string $header): void
    {
        self::assertNull($this->decision(self::policy(), 'OPTIONS', [self::ORIGIN], ['POST'], [$header]));
        self::assertSame(
            [
            'Access-Control-Allow-Origin' => self::ORIGIN,
            'Access-Control-Allow-Methods' => 'POST',
            'Access-Control-Allow-Headers' => \strtolower($header),
            'Access-Control-Max-Age' => '600',
        ],
            $this->decision(
                self::policy(['allowedHeaders' => [$header]]),
                'OPTIONS',
                [self::ORIGIN],
                ['POST'],
                [$header]
            )
        );
    }

    /** @return iterable<string, array{string}> */
    public static function safelistedHeaderNames(): iterable
    {
        foreach (['Accept', 'Accept-Language', 'Content-Language', 'Content-Type', 'Range'] as $header) {
            yield $header => [$header];
        }
    }

    public function testActualHeadersAreNotSubjectToPreflightHeaderAllowlist(): void
    {
        $policy = self::policy(['allowedHeaders' => []]);
        $request = $this->createMock(ServerRequestInterface::class);
        $request->expects(self::atLeastOnce())->method('getHeader')->with('Origin')->willReturn([self::ORIGIN]);
        $request->expects(self::atLeastOnce())->method('getMethod')->willReturn('POST');
        $request->expects(self::never())->method('getHeaders');
        $request->expects(self::never())->method('getHeaderLine');
        $request->expects(self::never())->method('hasHeader');
        $request->expects(self::never())->method('getBody');
        $request->expects(self::never())->method('getCookieParams');
        $request->expects(self::never())->method('getUri');
        $request->expects(self::never())->method('getAttribute');
        self::assertSame('simple', $policy->operation($request));
        self::assertSame(['Access-Control-Allow-Origin' => self::ORIGIN], $policy->evaluate($request, 'simple'));

        $actual = $this->request('POST', [self::ORIGIN], [], ['x-unlisted'], [
            'authorization' => ['private-authorization'],
            'content-type' => ['application/x-www-form-urlencoded'],
            'x-unlisted' => ['private-value'],
            'cookie' => ['private-cookie'],
        ]);
        self::assertSame('simple', $policy->operation($actual));
        self::assertSame(['Access-Control-Allow-Origin' => self::ORIGIN], $policy->evaluate($actual, 'simple'));
    }

    public function testEquivalentAllowlistsProduceIdenticalOrderedDecisions(): void
    {
        $first = self::policy([
            'allowedOrigins' => [self::ORIGIN, 'http://other.example.test'],
            'allowedMethods' => ['POST', 'GET'],
            'allowedHeaders' => ['X-Z', 'X-A'],
            'exposedHeaders' => ['X-Y', 'X-B'],
            'allowCredentials' => true,
        ]);
        $second = self::policy([
            'allowedOrigins' => ['http://other.example.test', self::ORIGIN],
            'allowedMethods' => ['GET', 'POST'],
            'allowedHeaders' => ['x-a', 'x-z'],
            'exposedHeaders' => ['x-b', 'x-y'],
            'allowCredentials' => true,
        ]);
        $preflight = [
            'Access-Control-Allow-Origin' => self::ORIGIN,
            'Access-Control-Allow-Credentials' => 'true',
            'Access-Control-Allow-Methods' => 'POST',
            'Access-Control-Allow-Headers' => 'x-a, x-z',
            'Access-Control-Max-Age' => '600',
        ];
        $simple = [
            'Access-Control-Allow-Origin' => self::ORIGIN,
            'Access-Control-Allow-Credentials' => 'true',
            'Access-Control-Expose-Headers' => 'x-b, x-y',
        ];
        foreach ([$first, $second] as $policy) {
            self::assertSame($preflight, $this->decision($policy, 'OPTIONS', [self::ORIGIN], ['POST'], ['X-Z, x-a']));
            self::assertSame($preflight, $this->decision($policy, 'OPTIONS', [self::ORIGIN], ['POST'], ['x-a', 'x-z']));
            self::assertSame($simple, $this->decision($policy, 'GET', [self::ORIGIN]));
        }
        self::assertSame([
            'Access-Control-Allow-Origin',
            'Access-Control-Allow-Credentials',
            'Access-Control-Allow-Methods',
            'Access-Control-Allow-Headers',
            'Access-Control-Expose-Headers',
            'Access-Control-Max-Age',
        ], CorsPolicy::RESPONSE_HEADER_NAMES);
        self::assertSame(['Origin'], CorsPolicy::varyHeaders('simple'));
        self::assertSame(
            ['Origin', 'Access-Control-Request-Method', 'Access-Control-Request-Headers'],
            CorsPolicy::varyHeaders('preflight'),
        );
    }

    public function testUnknownVaryOperationFailsWithFixedReason(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('http-cors-operation-invalid');
        CorsPolicy::varyHeaders('private-operation');
    }

    #[DataProvider('invalidOperations')]
    public function testEvaluationRejectsOperationsNotSelectedByClassification(
        string $operation,
        string $method,
        bool $enabled,
    ): void {
        $policy = self::policy(['enabled' => $enabled]);
        $request = $this->request($method, [self::ORIGIN], ['POST']);
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('http-cors-operation-invalid');
        $policy->evaluate($request, $operation);
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function invalidOperations(): iterable
    {
        yield 'unknown' => ['unknown', 'GET', true];
        yield 'wrong-case' => ['Simple', 'GET', true];
        yield 'preflight-for-get' => ['preflight', 'GET', true];
        yield 'simple-for-preflight' => ['simple', 'OPTIONS', true];
        yield 'disabled' => ['simple', 'GET', false];
    }

    #[DataProvider('throwingRequestOperations')]
    public function testUnexpectedPsr7ThrowablesPropagateByIdentity(string $boundary, bool $error): void
    {
        $policy = self::policy(['allowedHeaders' => ['X-A']]);
        $original = $error ? new \Error('private-psr7-failure') : new \InvalidArgumentException('private-psr7-failure');
        $originReads = 0;
        $methodReads = 0;
        $actualMethodReads = 0;
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getMethod')->willReturnCallback(
            static function () use ($boundary, $original, &$actualMethodReads): string {
                ++$actualMethodReads;
                if (
                    $boundary === 'actual-method'
                    || ($boundary === 'actual-method-evaluation' && $actualMethodReads === 2)
                ) {
                    throw $original;
                }

                return $boundary === 'actual-method-evaluation' ? 'GET' : 'OPTIONS';
            },
        );
        $request->method('getHeader')->willReturnCallback(
            static function (string $name) use ($boundary, $original, &$originReads, &$methodReads): array {
                if ($name === 'Origin') {
                    ++$originReads;
                    if ($boundary === 'origin-classification' || ($boundary === 'origin-evaluation' && $originReads === 2)) {
                        throw $original;
                    }

                    return [self::ORIGIN];
                }
                if ($name === 'Access-Control-Request-Method') {
                    ++$methodReads;
                    if ($boundary === 'method-classification' || ($boundary === 'requested-method' && $methodReads === 2)) {
                        throw $original;
                    }

                    return ['POST'];
                }
                if ($name === 'Access-Control-Request-Headers' && $boundary === 'requested-headers') {
                    throw $original;
                }

                return ['x-a'];
            },
        );
        try {
            if (\in_array($boundary, ['origin-classification', 'actual-method', 'method-classification'], true)) {
                $policy->operation($request);
            } else {
                $policy->evaluate($request, $boundary === 'actual-method-evaluation' ? 'simple' : 'preflight');
            }
        } catch (\Throwable $failure) {
            self::assertSame($original, $failure);

            return;
        }

        self::fail('Unexpected PSR-7 failure must propagate unchanged.');
    }

    /** @return iterable<string, array{string, bool}> */
    public static function throwingRequestOperations(): iterable
    {
        $boundaries = [
            'origin-classification',
            'actual-method',
            'actual-method-evaluation',
            'method-classification',
            'origin-evaluation',
            'requested-method',
            'requested-headers',
        ];
        foreach ($boundaries as $boundary) {
            yield $boundary . '-exception' => [$boundary, false];
            yield $boundary . '-error' => [$boundary, true];
        }
    }

    public function testPolicyDoesNotMutateRequestsOrRetainInvocationState(): void
    {
        $policy = self::policy(['allowedHeaders' => ['X-A']]);
        $before = \serialize($policy);
        $request = $this->createMock(ServerRequestInterface::class);
        $request->expects(self::atLeastOnce())->method('getHeader')->willReturnCallback(
            static fn (string $name): array => match ($name) {
                'Origin' => [self::ORIGIN],
                'Access-Control-Request-Method' => ['POST'],
                'Access-Control-Request-Headers' => ['X-A'],
                default => self::fail('Unexpected request header access.'),
            },
        );
        $request->expects(self::atLeastOnce())->method('getMethod')->willReturn('OPTIONS');
        foreach (new \ReflectionClass(ServerRequestInterface::class)->getMethods() as $method) {
            if (\str_starts_with($method->getName(), 'with') || \str_starts_with($method->getName(), 'without')) {
                $request->expects(self::never())->method($method->getName());
            }
        }
        $operation = $policy->operation($request);
        self::assertSame('preflight', $operation);
        $expected = [
            'Access-Control-Allow-Origin' => self::ORIGIN,
            'Access-Control-Allow-Methods' => 'POST',
            'Access-Control-Allow-Headers' => 'x-a',
            'Access-Control-Max-Age' => '600',
        ];
        self::assertSame($expected, $policy->evaluate($request, $operation));
        self::assertNull($this->decision($policy, 'GET', ['https://blocked.example.test']));
        self::assertNull($policy->operation($this->request('GET', [])));
        self::assertSame(
            ['Access-Control-Allow-Origin' => self::ORIGIN],
            $this->decision($policy, 'GET', [self::ORIGIN])
        );
        self::assertSame($expected, $policy->evaluate($request, $operation));
        self::assertSame($before, \serialize($policy));

        $reflection = new \ReflectionClass($policy);
        foreach ($reflection->getProperties() as $property) {
            self::assertFalse($property->isStatic());
            self::assertTrue($property->isReadOnly());
            self::assertContains($property->getName(), [
                'enabled',
                'allowedOrigins',
                'allowedMethods',
                'allowedHeaders',
                'exposedHeaders',
                'allowCredentials',
                'maxAge',
            ]);
        }
        foreach ($reflection->getMethods() as $method) {
            self::assertSame([], $method->getStaticVariables());
        }
    }

    /** @param array<string, mixed> $overrides */
    private static function policy(array $overrides = []): CorsPolicy
    {
        return new CorsPolicy(...\array_replace([
            'enabled' => true,
            'allowedOrigins' => [self::ORIGIN],
            'allowedMethods' => self::METHODS,
            'allowedHeaders' => [],
            'exposedHeaders' => [],
            'allowCredentials' => false,
            'maxAge' => 600,
        ], $overrides));
    }

    /**
     * @param list<mixed> $origins
     * @param list<mixed> $methods
     * @param list<mixed> $headers
     * @param array<string, list<string>> $additionalHeaders
     */
    private function request(
        string $method,
        array $origins,
        array $methods = [],
        array $headers = [],
        array $additionalHeaders = [],
    ): ServerRequestInterface {
        $fields = \array_replace($additionalHeaders, [
            'origin' => $origins,
            'access-control-request-method' => $methods,
            'access-control-request-headers' => $headers,
        ]);
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getMethod')->willReturn($method);
        $request->method('getHeader')->willReturnCallback(
            static fn (string $name): array => $fields[\strtolower($name)] ?? [],
        );
        $request->method('getHeaders')->willReturn(\array_filter($fields));

        return $request;
    }

    /**
     * @param list<mixed> $origins
     * @param list<mixed> $methods
     * @param list<mixed> $headers
     * @return array<string, string>|null
     */
    private function decision(
        CorsPolicy $policy,
        string $method,
        array $origins,
        array $methods = [],
        array $headers = [],
    ): ?array {
        $request = $this->request($method, $origins, $methods, $headers);
        $operation = $method === 'OPTIONS' && $methods !== [] ? 'preflight' : 'simple';
        self::assertSame($operation, $policy->operation($request));

        return $policy->evaluate($request, $operation);
    }

    /** @return list<string> */
    private static function origins(int $count): array
    {
        return \array_map(
            static fn (int $index): string => 'https://client-' . $index . '.example.test',
            \range(1, $count)
        );
    }

    /** @return list<string> */
    private static function headerNames(int $count): array
    {
        return \array_map(static fn (int $index): string => 'x-header-' . $index, \range(1, $count));
    }

    private static function longAuthority(): string
    {
        return \str_repeat('a', 63) . '.' . \str_repeat('b', 63) . '.' . \str_repeat('c', 63) . '.' . \str_repeat(
            'd',
            61,
        );
    }
}
