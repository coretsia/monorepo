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

use Coretsia\Contracts\Config\ConfigRuleset;
use Coretsia\Contracts\Config\ConfigValidationResult;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Context\ContextStore;
use Coretsia\Foundation\Id\UlidGenerator;
use Coretsia\Kernel\Artifacts\ArtifactEnvelopeFactory;
use Coretsia\Kernel\Artifacts\Builders\CompiledConfigBuilder;
use Coretsia\Kernel\Artifacts\Verifier\ArtifactSchemaValidator;
use Coretsia\Kernel\Config\ConfigValidator;
use Coretsia\Platform\Http\Cors\CorsPolicy;
use Coretsia\Platform\Http\Negotiation\ContentNegotiationPolicy;
use Coretsia\Platform\Http\Provider\HttpServiceProvider;
use Coretsia\Platform\Http\RequestId\RequestIdPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;

final class HttpConfigSubtreeShapeContractTest extends TestCase
{
    public function testDefaultsAreStrictSubtreeOnlyWithNineEmptyManualSlots(): void
    {
        $http = self::defaults();
        $rules = self::rules();

        self::assertArrayNotHasKey('http', $http);
        self::assertSame('external', $http['factory']);
        self::assertSame([
            'factory',
            'middleware',
            'correlation',
            'request_id',
            'tracing',
            'metrics',
            'access_log',
            'maintenance',
            'proxy',
            'debug',
            'context',
            'hosts',
            'security_headers',
            'https_redirect',
            'cors',
            'method_override',
            'negotiation',
            'request',
        ], \array_keys($http));

        self::assertSame([
            'enabled' => false,
            'header_name' => 'X-Request-Id',
            'accept_from_upstream' => false,
            'max_length' => 128,
        ], $http['request_id']);
        self::assertSame([
            'enabled' => true,
            'retry_after_default_seconds' => 60,
        ], $http['maintenance']);
        self::assertSame([
            'enabled' => false,
            'x_content_type_options' => 'nosniff',
            'x_frame_options' => 'deny',
            'referrer_policy' => 'no-referrer',
            'permissions_policy' => '',
            'csp' => '',
        ], $http['security_headers']);
        self::assertSame([
            'enabled' => false,
            'status' => 308,
            'allow_methods' => ['GET', 'HEAD'],
            'target_authority' => '',
        ], $http['https_redirect']);
        self::assertSame([
            'enabled' => false,
            'allowed_origins' => [],
            'allowed_methods' => ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
            'allowed_headers' => [],
            'exposed_headers' => ['X-Correlation-Id', 'X-Request-Id'],
            'allow_credentials' => false,
            'max_age' => 600,
        ], $http['cors']);
        self::assertSame([
            'enabled' => false,
            'allow_from_headers' => true,
            'allow_from_query' => false,
            'only_if_original_post' => true,
            'allowed_methods' => ['PUT', 'PATCH', 'DELETE'],
            'param_name' => '_method',
            'header_name' => 'X-Http-Method-Override',
        ], $http['method_override']);
        self::assertSame([
            'enabled' => false,
            'supported' => ['json', 'html'],
            'default' => 'json',
            'allow_query_param' => true,
            'query_param_name' => '_format',
            'strict_accept' => false,
        ], $http['negotiation']);
        self::assertSame([
            'enabled' => false,
            'max_fields' => 1024,
            'max_depth' => 16,
        ], $http['request']['form']);
        self::assertSame(
            [
                'enabled',
                'allowed_origins',
                'allowed_methods',
                'allowed_headers',
                'exposed_headers',
                'allow_credentials',
                'max_age',
            ],
            \array_keys($http['cors']),
        );
        self::assertSame(['max_body_bytes', 'json', 'form'], \array_keys($http['request']));
        self::assertSame(['enabled', 'max_fields', 'max_depth'], \array_keys($http['request']['form']));
        self::assertSame(
            \array_keys($http['cors']),
            \array_keys($rules['keys']['cors']['keys']),
        );
        self::assertSame(
            \array_keys($http['request']['form']),
            \array_keys($rules['keys']['request']['keys']['form']['keys']),
        );
        self::assertSame([
            'endpoints' => [
                'enabled' => false,
            ],
            'allowlist' => ['127.0.0.1', '::1'],
            'token_sha256' => '',
            'paths' => [
                'enabled' => ['headers', 'modules', 'config', 'cache'],
            ],
            'config' => [
                'allowlist' => [],
            ],
        ], $http['debug']);

        foreach (['endpoints', 'paths', 'config'] as $section) {
            self::assertSame(
                \array_keys($http['debug'][$section]),
                \array_keys($rules['keys']['debug']['keys'][$section]['keys']),
            );
        }

        foreach (
            [
                'maintenance',
                'security_headers',
                'https_redirect',
                'cors',
                'method_override',
                'negotiation',
                'debug',
            ] as $section
        ) {
            self::assertSame(
                \array_keys($http[$section]),
                \array_keys($rules['keys'][$section]['keys']),
            );
        }

        self::assertSame([
            'system_pre',
            'system',
            'system_post',
            'app_pre',
            'app',
            'app_post',
            'route_pre',
            'route',
            'route_post',
        ], \array_keys($http['middleware']));
        foreach ($http['middleware'] as $slot => $services) {
            self::assertSame([], $services, $slot);
        }
        self::assertSame(1, $rules['schemaVersion']);
        self::assertSame('http', $rules['configRoot']);
        self::assertFalse($rules['additionalKeys']);
        self::assertSame(\array_keys($rules['keys']), \array_keys($http));
        self::assertTrue(self::validate($http)->isSuccess());
        self::assertNoReservedDirectives($http);
        self::assertArrayNotHasKey('auto', $http['middleware']);
        self::assertArrayNotHasKey('auto', $rules['keys']['middleware']['keys']);
    }

    #[DataProvider('supportedFactories')]
    public function testExactlyTheSupportedFactorySelectionsPassCanonicalValidation(string $factory): void
    {
        $http = self::defaults();
        $http['factory'] = $factory;

        self::assertTrue(self::validate($http)->isSuccess());
    }

    /** @return iterable<string, array{string}> */
    public static function supportedFactories(): iterable
    {
        foreach (['external', 'nyholm', 'guzzlehttp', 'laminas', 'slim'] as $factory) {
            yield $factory => [$factory];
        }
    }

    #[DataProvider('rejectedFactories')]
    public function testUnsupportedAutoAndArbitraryFactorySelectorsFailCanonicalValidation(mixed $factory): void
    {
        $http = self::defaults();
        $http['factory'] = $factory;
        $result = self::validate($http);

        self::assertTrue($result->isFailure());
        self::assertNotEmpty($result->violations());
    }

    /** @return iterable<string, array{mixed}> */
    public static function rejectedFactories(): iterable
    {
        yield 'empty' => [''];
        yield 'auto' => ['auto'];
        yield 'uppercase' => ['Nyholm'];
        yield 'arbitrary-class' => ['App\\Http\\Psr17Factory'];
        yield 'unrecognized' => ['custom'];
        yield 'null' => [null];
        yield 'integer' => [123];
        yield 'array' => [['factory' => 'nyholm']];
    }

    public function testUnknownNestedKeysAndReservedDirectivesFailCanonicalValidation(): void
    {
        $mutations = [
            static function (array &$http): void {
                $http['http'] = [];
            },
            static function (array &$http): void {
                $http['@remove'] = true;
            },
            static function (array &$http): void {
                $http['middleware']['auto'] = [];
            },
            static function (array &$http): void {
                $http['middleware']['system']['@replace'] = [];
            },
            static function (array &$http): void {
                $http['tracing']['@enabled'] = true;
            },
            static function (array &$http): void {
                $http['request']['json']['extra'] = true;
            },
            static function (array &$http): void {
                $http['request']['form']['extra'] = true;
            },
            static function (array &$http): void {
                $http['cors']['extra'] = true;
            },
            static function (array &$http): void {
                $http['correlation']['enabled'] = 'true';
            },
        ];
        foreach ($mutations as $mutate) {
            $http = self::defaults();
            $mutate($http);
            self::assertTrue(self::validate($http)->isFailure());
        }
    }

    public function testFormMapAndAllDeclaredKeysAreRequired(): void
    {
        $http = self::defaults();
        unset($http['request']['form']);

        self::assertTrue(self::validate($http)->isFailure());

        foreach (['enabled', 'max_fields', 'max_depth'] as $key) {
            $http = self::defaults();
            unset($http['request']['form'][$key]);

            self::assertTrue(self::validate($http)->isFailure(), 'request.form.' . $key);
        }
    }

    public function testFormMapRejectsUnknownKeysAndReservedDirectives(): void
    {
        foreach (['unknown', '@enabled', '@replace', '@append', '@remove'] as $key) {
            $http = self::defaults();
            $http['request']['form'][$key] = [];

            self::assertTrue(self::validate($http)->isFailure(), $key);
        }
    }

    public function testFormSectionMustBeAStrictMap(): void
    {
        foreach ([null, false, 'disabled', [], [false]] as $value) {
            $http = self::defaults();
            $http['request']['form'] = $value;

            self::assertTrue(self::validate($http)->isFailure());
        }
    }

    #[DataProvider('invalidFormValues')]
    public function testInvalidFormValuesFailCanonicalValidationEvenWhenDisabled(
        string $key,
        mixed $value,
    ): void {
        $http = self::defaults();
        $http['request']['form']['enabled'] = false;
        $http['request']['form'][$key] = $value;

        self::assertTrue(self::validate($http)->isFailure());
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function invalidFormValues(): iterable
    {
        foreach (['true', 'false', 1, 0, 1.0, null, []] as $index => $value) {
            yield 'enabled-' . $index => ['enabled', $value];
        }

        foreach (
            [
                'max_fields' => [0, 4097, '1024', 1024.0, true, null, []],
                'max_depth' => [0, 33, '16', 16.0, false, null, []],
            ] as $key => $values
        ) {
            foreach ($values as $index => $value) {
                yield $key . '-' . $index => [$key, $value];
            }
        }
    }

    public function testFormIntegerBoundariesPassCanonicalValidation(): void
    {
        foreach ([false, true] as $enabled) {
            foreach ([1, 1024, 4096] as $maxFields) {
                foreach ([1, 16, 32] as $maxDepth) {
                    $http = self::defaults();
                    $http['request']['form'] = [
                        'enabled' => $enabled,
                        'max_fields' => $maxFields,
                        'max_depth' => $maxDepth,
                    ];

                    self::assertTrue(self::validate($http)->isSuccess());
                }
            }
        }
    }

    public function testCorsMapAndAllDeclaredKeysAreRequired(): void
    {
        $http = self::defaults();
        unset($http['cors']);

        self::assertTrue(self::validate($http)->isFailure());

        foreach (\array_keys(self::defaults()['cors']) as $key) {
            $http = self::defaults();
            unset($http['cors'][$key]);

            self::assertTrue(self::validate($http)->isFailure(), 'cors.' . $key);
        }
    }

    public function testCorsMapRejectsUnknownKeysAndReservedDirectives(): void
    {
        foreach (['unknown', '@enabled', '@replace', '@append', '@remove'] as $key) {
            $http = self::defaults();
            $http['cors'][$key] = [];

            self::assertTrue(self::validate($http)->isFailure(), $key);
        }
    }

    public function testCorsSectionMustBeAStrictMapAndListsMustBeLists(): void
    {
        foreach ([null, false, 'disabled', [], [false]] as $value) {
            $http = self::defaults();
            $http['cors'] = $value;

            self::assertTrue(self::validate($http)->isFailure());
        }

        foreach (['allowed_origins', 'allowed_methods', 'allowed_headers', 'exposed_headers'] as $key) {
            $http = self::defaults();
            $http['cors'][$key] = ['named' => 'value'];

            self::assertTrue(self::validate($http)->isFailure(), $key);
        }
    }

    #[DataProvider('invalidCorsValues')]
    public function testInvalidCorsStructuralValuesFailEvenWhenDisabled(string $key, mixed $value): void
    {
        $http = self::defaults();
        $http['cors']['enabled'] = false;
        $http['cors'][$key] = $value;

        self::assertTrue(self::validate($http)->isFailure(), $key);
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function invalidCorsValues(): iterable
    {
        foreach ([null, 'true', 'false', 1, 0, 1.0, []] as $index => $value) {
            yield 'enabled-' . $index => ['enabled', $value];
            yield 'credentials-' . $index => ['allow_credentials', $value];
        }

        foreach ([null, false, 'GET', ['GET' => 'GET'], [123], [true], [null], [[]]] as $index => $value) {
            yield 'origins-' . $index => ['allowed_origins', $value];
            yield 'allowed-headers-' . $index => ['allowed_headers', $value];
            yield 'exposed-headers-' . $index => ['exposed_headers', $value];
        }

        foreach (
            [
                null,
                false,
                'GET',
                ['GET' => 'GET'],
                ['get'],
                ['CONNECT'],
                [123],
                [true],
                [null],
                [[]],
            ] as $index => $value
        ) {
            yield 'methods-' . $index => ['allowed_methods', $value];
        }

        foreach ([-1, 86401, '600', 600.0, true, false, null, []] as $index => $value) {
            yield 'max-age-' . $index => ['max_age', $value];
        }
    }

    public function testCorsMethodAndMaxAgeBoundariesPassCanonicalValidation(): void
    {
        foreach ([false, true] as $enabled) {
            foreach ([0, 600, 86400] as $maxAge) {
                foreach ([[], ['GET'], ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS']] as $methods) {
                    $http = self::defaults();
                    $http['cors']['enabled'] = $enabled;
                    $http['cors']['allowed_methods'] = $methods;
                    $http['cors']['max_age'] = $maxAge;

                    self::assertTrue(self::validate($http)->isSuccess());
                }
            }
        }
    }

    public function testCorsSemanticValidationRemainsOwnedByCorsPolicy(): void
    {
        $invalidPolicies = [
            'origin-syntax' => ['allowed_origins' => ['https://example.test/path']],
            'origin-duplicate' => ['allowed_origins' => ['https://example.test', 'https://example.test']],
            'origin-cardinality' => ['allowed_origins' => \array_fill(0, 65, 'https://example.test')],
            'method-duplicate' => ['allowed_methods' => ['GET', 'GET']],
            'header-token' => ['allowed_headers' => ['bad/name']],
            'header-duplicate' => ['allowed_headers' => ['X-Test', 'x-test']],
            'header-cardinality' => ['allowed_headers' => \array_fill(0, 65, 'X-Test')],
            'exposed-header-duplicate' => ['exposed_headers' => ['X-Test', 'x-test']],
            'wildcard-credentials' => [
                'allowed_origins' => ['*'],
                'allow_credentials' => true,
            ],
        ];

        foreach ($invalidPolicies as $name => $overrides) {
            $http = self::defaults();
            $http['cors'] = \array_replace($http['cors'], $overrides);

            self::assertTrue(self::validate($http)->isSuccess(), $name);

            try {
                new CorsPolicy(
                    $http['cors']['enabled'],
                    $http['cors']['allowed_origins'],
                    $http['cors']['allowed_methods'],
                    $http['cors']['allowed_headers'],
                    $http['cors']['exposed_headers'],
                    $http['cors']['allow_credentials'],
                    $http['cors']['max_age'],
                );
                self::fail('Expected CorsPolicy semantic validation to reject ' . $name . '.');
            } catch (\InvalidArgumentException $exception) {
                self::assertStringStartsWith('http-cors-', $exception->getMessage(), $name);
            }
        }
    }

    public function testMethodOverrideMapAndAllDeclaredKeysAreRequired(): void
    {
        $http = self::defaults();
        unset($http['method_override']);

        self::assertTrue(self::validate($http)->isFailure());

        foreach ([false, true] as $enabled) {
            foreach (\array_keys(self::defaults()['method_override']) as $key) {
                $http = self::defaults();
                $http['method_override']['enabled'] = $enabled;
                unset($http['method_override'][$key]);

                self::assertTrue(self::validate($http)->isFailure(), 'method_override.' . $key);
            }
        }
    }

    public function testMethodOverrideMapRejectsUnknownKeysAndReservedDirectives(): void
    {
        foreach (['unknown', '@enabled', '@replace', '@append', '@remove', '@prepend', '@merge'] as $key) {
            $http = self::defaults();
            $http['method_override'][$key] = [];

            self::assertTrue(self::validate($http)->isFailure(), $key);
        }
    }

    public function testMethodOverrideSectionMustBeAStrictMap(): void
    {
        foreach ([null, false, 'disabled', [], [false]] as $value) {
            $http = self::defaults();
            $http['method_override'] = $value;

            self::assertTrue(self::validate($http)->isFailure());
        }
    }

    #[DataProvider('invalidMethodOverrideValues')]
    public function testInvalidMethodOverrideStructuralValuesFailEvenWhenDisabled(
        string $key,
        mixed $value,
    ): void {
        $http = self::defaults();
        $http['method_override']['enabled'] = false;
        $http['method_override'][$key] = $value;

        self::assertTrue(self::validate($http)->isFailure(), $key);
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function invalidMethodOverrideValues(): iterable
    {
        foreach (
            ['enabled', 'allow_from_headers', 'allow_from_query', 'only_if_original_post'] as $key
        ) {
            foreach ([null, 'true', 'false', 1, 0, 1.0, []] as $index => $value) {
                yield $key . '-' . $index => [$key, $value];
            }
        }

        foreach (
            [
                null,
                false,
                'PUT',
                ['named' => 'PUT'],
                [1 => 'PUT'],
                ['put'],
                ['patch'],
                ['delete'],
                ['GET'],
                ['POST'],
                ['HEAD'],
                ['OPTIONS'],
                ['CONNECT'],
                ['TRACE'],
                ['CUSTOM'],
                ['PUT', 'get'],
                [123],
                [true],
                [null],
                [[]],
            ] as $index => $value
        ) {
            yield 'allowed-methods-' . $index => ['allowed_methods', $value];
        }

        foreach (['param_name', 'header_name'] as $key) {
            foreach (['', 'two words', "value\t", "value\n", null, false, 123, []] as $index => $value) {
                yield $key . '-' . $index => [$key, $value];
            }
        }
    }

    public function testMethodOverrideCanonicalAllowlistsAndDisabledSourcesPassCanonicalValidation(): void
    {
        foreach ([false, true] as $enabled) {
            foreach ([[], ['PUT'], ['PATCH'], ['DELETE'], ['PUT', 'PATCH', 'DELETE']] as $methods) {
                $http = self::defaults();
                $http['method_override']['enabled'] = $enabled;
                $http['method_override']['allow_from_headers'] = false;
                $http['method_override']['allow_from_query'] = false;
                $http['method_override']['allowed_methods'] = $methods;

                self::assertTrue(self::validate($http)->isSuccess());
            }
        }
    }

    public function testNegotiationMapAndAllDeclaredKeysAreRequired(): void
    {
        $http = self::defaults();
        unset($http['negotiation']);

        self::assertTrue(self::validate($http)->isFailure());

        foreach ([false, true] as $enabled) {
            foreach (\array_keys(self::defaults()['negotiation']) as $key) {
                $http = self::defaults();
                $http['negotiation']['enabled'] = $enabled;
                unset($http['negotiation'][$key]);

                self::assertTrue(self::validate($http)->isFailure(), 'negotiation.' . $key);
            }
        }
    }

    public function testNegotiationMapRejectsUnknownKeysAndReservedDirectives(): void
    {
        foreach ([false, true] as $enabled) {
            foreach (['unknown', '@enabled', '@replace', '@append', '@remove', '@prepend', '@merge'] as $key) {
                $http = self::defaults();
                $http['negotiation']['enabled'] = $enabled;
                $http['negotiation'][$key] = [];

                self::assertTrue(self::validate($http)->isFailure(), $key);
            }
        }
    }

    public function testNegotiationSectionMustBeAStrictMap(): void
    {
        foreach ([null, false, 'disabled', [], [false]] as $value) {
            $http = self::defaults();
            $http['negotiation'] = $value;

            self::assertTrue(self::validate($http)->isFailure());
        }
    }

    #[DataProvider('invalidNegotiationValues')]
    public function testInvalidNegotiationStructuralValuesFailEvenWhenDisabled(
        string $key,
        mixed $value,
    ): void {
        foreach ([false, true] as $enabled) {
            $http = self::defaults();
            $http['negotiation']['enabled'] = $enabled;
            $http['negotiation'][$key] = $value;

            self::assertTrue(self::validate($http)->isFailure(), $key);
        }
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function invalidNegotiationValues(): iterable
    {
        foreach (['enabled', 'allow_query_param', 'strict_accept'] as $key) {
            foreach ([null, 'true', 'false', 1, 0, 1.0, []] as $index => $value) {
                yield $key . '-' . $index => [$key, $value];
            }
        }

        foreach (
            [
                null,
                false,
                'json',
                ['named' => 'json'],
                [1 => 'html'],
                ['JSON'],
                ['HTML'],
                ['xml'],
                ['json', 'xml'],
                [''],
                [123],
                [true],
                [null],
                [[]],
            ] as $index => $value
        ) {
            yield 'supported-' . $index => ['supported', $value];
        }

        foreach (['', 'JSON', 'HTML', 'xml', ' json', null, false, 123, []] as $index => $value) {
            yield 'default-' . $index => ['default', $value];
        }

        foreach (['', 'two words', "value\t", "value\n", null, false, 123, []] as $index => $value) {
            yield 'query-param-name-' . $index => ['query_param_name', $value];
        }
    }

    public function testNegotiationCanonicalFormatsAndOrdersPassCanonicalValidation(): void
    {
        foreach ([false, true] as $enabled) {
            foreach ([['json'], ['html'], ['json', 'html'], ['html', 'json']] as $supported) {
                foreach ($supported as $default) {
                    $http = self::defaults();
                    $http['negotiation']['enabled'] = $enabled;
                    $http['negotiation']['supported'] = $supported;
                    $http['negotiation']['default'] = $default;
                    $http['negotiation']['allow_query_param'] = false;
                    $http['negotiation']['strict_accept'] = true;

                    self::assertTrue(self::validate($http)->isSuccess());
                }
            }
        }
    }

    public function testNegotiationSemanticValidationRemainsOwnedByContentNegotiationPolicy(): void
    {
        $invalidPolicies = [
            'empty-supported' => [
                ['supported' => []],
                'http-negotiation-supported-invalid',
            ],
            'duplicate-supported' => [
                ['supported' => ['json', 'json']],
                'http-negotiation-supported-invalid',
            ],
            'default-not-supported' => [
                ['supported' => ['html']],
                'http-negotiation-default-invalid',
            ],
            'digit-first' => [
                ['query_param_name' => '1format'],
                'http-negotiation-query-param-name-invalid',
            ],
            'hyphen-first' => [
                ['query_param_name' => '-format'],
                'http-negotiation-query-param-name-invalid',
            ],
            'brackets' => [
                ['query_param_name' => '_format[]'],
                'http-negotiation-query-param-name-invalid',
            ],
            'dot' => [
                ['query_param_name' => '_format.other'],
                'http-negotiation-query-param-name-invalid',
            ],
            'non-ascii' => [
                ['query_param_name' => "f\xC3\xA9rmat"],
                'http-negotiation-query-param-name-invalid',
            ],
            'too-long' => [
                ['query_param_name' => \str_repeat('a', 65)],
                'http-negotiation-query-param-name-invalid',
            ],
        ];

        foreach ([false, true] as $enabled) {
            foreach ($invalidPolicies as $name => [$overrides, $reason]) {
                $http = self::defaults();
                $http['negotiation']['enabled'] = $enabled;
                $http['negotiation'] = \array_replace($http['negotiation'], $overrides);

                self::assertTrue(self::validate($http)->isSuccess(), $name);

                try {
                    new ContentNegotiationPolicy(
                        $http['negotiation']['enabled'],
                        $http['negotiation']['supported'],
                        $http['negotiation']['default'],
                        $http['negotiation']['allow_query_param'],
                        $http['negotiation']['query_param_name'],
                        $http['negotiation']['strict_accept'],
                    );
                    self::fail('Expected ContentNegotiationPolicy semantic validation to reject ' . $name . '.');
                } catch (\InvalidArgumentException $exception) {
                    self::assertSame($reason, $exception->getMessage(), $name);
                    self::assertSame(0, $exception->getCode(), $name);
                    self::assertNull($exception->getPrevious(), $name);
                }
            }
        }
    }

    public function testRequestIdMapAndAllDeclaredKeysAreRequired(): void
    {
        $http = self::defaults();
        unset($http['request_id']);

        self::assertTrue(self::validate($http)->isFailure());

        foreach (['enabled', 'header_name', 'accept_from_upstream', 'max_length'] as $key) {
            $http = self::defaults();
            unset($http['request_id'][$key]);

            self::assertTrue(self::validate($http)->isFailure(), $key);
        }
    }

    #[DataProvider('invalidRequestIdMaps')]
    public function testRequestIdMustBeAStrictMap(mixed $requestId): void
    {
        $http = self::defaults();
        $http['request_id'] = $requestId;

        self::assertTrue(self::validate($http)->isFailure());
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidRequestIdMaps(): iterable
    {
        yield 'null' => [null];
        yield 'boolean' => [false];
        yield 'string' => ['disabled'];
        yield 'empty-map' => [[]];
        yield 'list' => [[false, 'X-Request-Id', false, 128]];
    }

    public function testRequestIdMapRejectsUnknownKeysAndReservedDirectives(): void
    {
        foreach (['unknown', '@enabled', '@replace', '@append', '@remove'] as $key) {
            $http = self::defaults();
            $http['request_id'][$key] = [];

            self::assertTrue(self::validate($http)->isFailure());
        }
    }

    #[DataProvider('invalidRequestIdValues')]
    public function testInvalidRequestIdValuesFailCanonicalValidationEvenWhenDisabled(
        string $key,
        mixed $value,
    ): void {
        $http = self::defaults();
        $http['request_id']['enabled'] = false;
        $http['request_id'][$key] = $value;

        $result = self::validate($http);

        self::assertTrue($result->isFailure());
        self::assertNotEmpty($result->violations());
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function invalidRequestIdValues(): iterable
    {
        foreach (['enabled', 'accept_from_upstream'] as $key) {
            yield $key . '-string' => [$key, 'true'];
            yield $key . '-false-string' => [$key, 'false'];
            yield $key . '-integer' => [$key, 1];
            yield $key . '-zero' => [$key, 0];
            yield $key . '-float' => [$key, 1.0];
            yield $key . '-null' => [$key, null];
            yield $key . '-array' => [$key, []];
        }

        yield 'header-empty' => ['header_name', ''];
        yield 'header-space' => ['header_name', 'X Request Id'];
        yield 'header-tab' => ['header_name', "X-Request-Id\t"];
        yield 'header-newline' => ['header_name', "X-Request-Id\n"];
        yield 'header-integer' => ['header_name', 123];
        yield 'header-boolean' => ['header_name', false];
        yield 'header-null' => ['header_name', null];
        yield 'header-array' => ['header_name', []];

        yield 'length-below-minimum' => ['max_length', 25];
        yield 'length-above-maximum' => ['max_length', 129];
        yield 'length-string' => ['max_length', '128'];
        yield 'length-float' => ['max_length', 128.0];
        yield 'length-true' => ['max_length', true];
        yield 'length-false' => ['max_length', false];
        yield 'length-null' => ['max_length', null];
        yield 'length-array' => ['max_length', []];
    }

    #[DataProvider('validRequestIdLengthBoundaries')]
    public function testRequestIdLengthBoundariesPassCanonicalValidation(int $maxLength): void
    {
        foreach ([false, true] as $enabled) {
            foreach ([false, true] as $acceptFromUpstream) {
                $http = self::defaults();
                $http['request_id'] = [
                    'enabled' => $enabled,
                    'header_name' => 'X-Edge-Request-Id',
                    'accept_from_upstream' => $acceptFromUpstream,
                    'max_length' => $maxLength,
                ];

                self::assertTrue(self::validate($http)->isSuccess());
            }
        }
    }

    /** @return iterable<string, array{int}> */
    public static function validRequestIdLengthBoundaries(): iterable
    {
        yield 'minimum' => [26];
        yield 'maximum' => [128];
    }

    #[DataProvider('semanticallyInvalidRequestIdHeaderNames')]
    public function testRequestIdHeaderSemanticsRemainOwnedByRequestIdPolicy(string $headerName): void
    {
        $http = self::defaults();
        $http['request_id']['header_name'] = $headerName;

        self::assertTrue(self::validate($http)->isSuccess());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('http-request-id-header-invalid');

        $context = new ContextStore();
        new RequestIdPolicy(
            $context,
            $context,
            new UlidGenerator(),
            false,
            $headerName,
            false,
            128,
        );
    }

    /** @return iterable<string, array{string}> */
    public static function semanticallyInvalidRequestIdHeaderNames(): iterable
    {
        yield 'correlation-header' => ['X-Correlation-Id'];
        yield 'protected-header' => ['Authorization'];
        yield 'invalid-delimiter' => ['X_Request_Id'];
        yield 'invalid-token-character' => ['X:-Request-Id'];
        yield 'oversized-header' => [\str_repeat('A', 118) . '-Request-Id'];
    }

    public function testHardeningMapsAndAllDeclaredKeysAreRequired(): void
    {
        foreach (['maintenance', 'security_headers', 'https_redirect'] as $section) {
            $http = self::defaults();
            $keys = \array_keys($http[$section]);
            unset($http[$section]);

            self::assertTrue(self::validate($http)->isFailure(), $section);

            foreach ($keys as $key) {
                $http = self::defaults();
                unset($http[$section][$key]);

                self::assertTrue(
                    self::validate($http)->isFailure(),
                    $section . '.' . $key,
                );
            }
        }
    }

    public function testHardeningMapsRejectUnknownKeysAndReservedDirectives(): void
    {
        foreach (['maintenance', 'security_headers', 'https_redirect'] as $section) {
            foreach (['unknown', '@enabled', '@replace', '@append', '@remove'] as $key) {
                $http = self::defaults();
                $http[$section][$key] = [];

                self::assertTrue(self::validate($http)->isFailure());
            }
        }
    }

    public function testHardeningSectionsMustBeStrictMaps(): void
    {
        foreach (['maintenance', 'security_headers', 'https_redirect'] as $section) {
            foreach ([null, false, 'disabled', [], [false]] as $value) {
                $http = self::defaults();
                $http[$section] = $value;

                self::assertTrue(self::validate($http)->isFailure(), $section);
            }
        }
    }

    #[DataProvider('invalidHardeningValues')]
    public function testInvalidHardeningValuesFailCanonicalValidationEvenWhenDisabled(
        string $section,
        string $key,
        mixed $value,
    ): void {
        $http = self::defaults();
        $http[$section]['enabled'] = false;
        $http[$section][$key] = $value;

        $result = self::validate($http);

        self::assertTrue($result->isFailure());
        self::assertNotEmpty($result->violations());
    }

    /** @return iterable<string, array{string, string, mixed}> */
    public static function invalidHardeningValues(): iterable
    {
        foreach (['maintenance', 'security_headers', 'https_redirect'] as $section) {
            foreach (['true', 'false', 1, 0, 1.0, null, []] as $index => $value) {
                yield $section . '-enabled-' . $index => [$section, 'enabled', $value];
            }
        }

        foreach (
            [
                -1,
                0,
                86401,
                '60',
                60.0,
                true,
                false,
                null,
                [],
            ] as $index => $value
        ) {
            yield 'maintenance-retry-after-' . $index => [
                'maintenance',
                'retry_after_default_seconds',
                $value,
            ];
        }

        foreach (
            [
                'x_content_type_options',
                'x_frame_options',
                'referrer_policy',
                'permissions_policy',
                'csp',
            ] as $key
        ) {
            foreach ([null, false, 123, []] as $index => $value) {
                yield $key . '-type-' . $index => ['security_headers', $key, $value];
            }
        }

        yield 'content-type-unsupported' => ['security_headers', 'x_content_type_options', ''];
        yield 'content-type-uppercase' => ['security_headers', 'x_content_type_options', 'NOSNIFF'];
        yield 'frame-unsupported' => ['security_headers', 'x_frame_options', 'allowall'];
        yield 'frame-uppercase' => ['security_headers', 'x_frame_options', 'DENY'];
        yield 'referrer-unsupported' => ['security_headers', 'referrer_policy', 'unknown'];

        foreach ([301, 302, 303, 306, 309, '307', '308', 308.0, true, null, []] as $index => $value) {
            yield 'status-' . $index => ['https_redirect', 'status', $value];
        }

        foreach (
            [
                null,
                false,
                'GET',
                ['method' => 'GET'],
                [1 => 'GET'],
                ['get'],
                ['CONNECT'],
                ['TRACE'],
                [123],
                [true],
                [null],
                [['GET']],
            ] as $index => $value
        ) {
            yield 'allow-methods-' . $index => ['https_redirect', 'allow_methods', $value];
        }

        foreach ([null, false, 123, []] as $index => $value) {
            yield 'target-authority-' . $index => ['https_redirect', 'target_authority', $value];
        }
    }

    public function testMaintenanceRetryAfterBoundariesPassCanonicalValidation(): void
    {
        foreach ([false, true] as $enabled) {
            foreach ([1, 60, 86400] as $retryAfterSeconds) {
                $http = self::defaults();
                $http['maintenance'] = [
                    'enabled' => $enabled,
                    'retry_after_default_seconds' => $retryAfterSeconds,
                ];

                self::assertTrue(self::validate($http)->isSuccess());
            }
        }
    }

    public function testCanonicalHardeningValuesPassStructuralValidation(): void
    {
        foreach ([false, true] as $enabled) {
            foreach (['deny', 'sameorigin'] as $frameOptions) {
                foreach (
                    [
                        'no-referrer',
                        'no-referrer-when-downgrade',
                        'origin',
                        'origin-when-cross-origin',
                        'same-origin',
                        'strict-origin',
                        'strict-origin-when-cross-origin',
                        'unsafe-url',
                    ] as $referrerPolicy
                ) {
                    $http = self::defaults();
                    $http['security_headers']['enabled'] = $enabled;
                    $http['security_headers']['x_frame_options'] = $frameOptions;
                    $http['security_headers']['referrer_policy'] = $referrerPolicy;

                    self::assertTrue(self::validate($http)->isSuccess());
                }
            }

            foreach ([307, 308] as $status) {
                foreach ([[], ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS']] as $methods) {
                    $http = self::defaults();
                    $http['https_redirect'] = [
                        'enabled' => $enabled,
                        'status' => $status,
                        'allow_methods' => $methods,
                        'target_authority' => 'example.test:8443',
                    ];

                    self::assertTrue(self::validate($http)->isSuccess());
                }
            }
        }
    }

    public function testHardeningSemanticValidationRemainsOwnedByImmutablePolicies(): void
    {
        $http = self::defaults();
        $http['security_headers']['csp'] = \str_repeat('a', 4097);
        $http['https_redirect']['enabled'] = true;
        $http['https_redirect']['allow_methods'] = ['GET', 'GET'];

        self::assertTrue(self::validate($http)->isSuccess());
    }

    public function testDebugMapsAndAllDeclaredKeysAreRequired(): void
    {
        $http = self::defaults();
        unset($http['debug']);

        self::assertTrue(self::validate($http)->isFailure());

        foreach (\array_keys(self::defaults()['debug']) as $key) {
            $http = self::defaults();
            unset($http['debug'][$key]);

            self::assertTrue(self::validate($http)->isFailure(), 'debug.' . $key);
        }

        foreach (
            [
                'endpoints' => 'enabled',
                'paths' => 'enabled',
                'config' => 'allowlist',
            ] as $section => $key
        ) {
            $http = self::defaults();
            unset($http['debug'][$section][$key]);

            self::assertTrue(
                self::validate($http)->isFailure(),
                'debug.' . $section . '.' . $key,
            );
        }
    }

    public function testDebugMapsRejectUnknownKeysAndReservedDirectives(): void
    {
        foreach (['unknown', '@enabled', '@replace', '@append', '@remove'] as $key) {
            $http = self::defaults();
            $http['debug'][$key] = [];

            self::assertTrue(self::validate($http)->isFailure());

            foreach (['endpoints', 'paths', 'config'] as $section) {
                $http = self::defaults();
                $http['debug'][$section][$key] = [];

                self::assertTrue(self::validate($http)->isFailure());
            }
        }
    }

    public function testDebugSectionsMustBeStrictMaps(): void
    {
        foreach ([null, false, 'disabled', [], [false]] as $value) {
            $http = self::defaults();
            $http['debug'] = $value;

            self::assertTrue(self::validate($http)->isFailure());

            foreach (['endpoints', 'paths', 'config'] as $section) {
                $http = self::defaults();
                $http['debug'][$section] = $value;

                self::assertTrue(
                    self::validate($http)->isFailure(),
                    'debug.' . $section,
                );
            }
        }
    }

    /**
     * @param non-empty-list<string> $path
     */
    #[DataProvider('invalidDebugValues')]
    public function testInvalidDebugValuesFailCanonicalValidationEvenWhenDisabled(
        array $path,
        mixed $value,
    ): void {
        $http = self::defaults();
        $target = &$http['debug'];

        foreach ($path as $segment) {
            $target = &$target[$segment];
        }

        $target = $value;
        unset($target);

        $result = self::validate($http);

        self::assertTrue($result->isFailure());
        self::assertNotEmpty($result->violations());
    }

    /** @return iterable<string, array{non-empty-list<string>, mixed}> */
    public static function invalidDebugValues(): iterable
    {
        yield 'enabled-string' => [['endpoints', 'enabled'], 'true'];
        yield 'enabled-integer' => [['endpoints', 'enabled'], 1];
        yield 'enabled-null' => [['endpoints', 'enabled'], null];
        yield 'enabled-list' => [['endpoints', 'enabled'], []];

        yield 'digest-null' => [['token_sha256'], null];
        yield 'digest-boolean' => [['token_sha256'], false];
        yield 'digest-integer' => [['token_sha256'], 123];
        yield 'digest-list' => [['token_sha256'], []];

        yield 'operations-string' => [['paths', 'enabled'], 'headers'];
        yield 'operations-map' => [['paths', 'enabled'], ['first' => 'headers']];
        yield 'operations-null' => [['paths', 'enabled'], null];
        yield 'operations-integer' => [['paths', 'enabled'], [1]];
        yield 'operations-unknown' => [['paths', 'enabled'], ['unknown']];
        yield 'operations-uppercase' => [['paths', 'enabled'], ['HEADERS']];
        yield 'operations-empty-name' => [['paths', 'enabled'], ['']];

        foreach (
            [
                'ip-allowlist' => ['allowlist'],
                'config-allowlist' => ['config', 'allowlist'],
            ] as $name => $path
        ) {
            yield $name . '-null' => [$path, null];
            yield $name . '-string' => [$path, 'invalid'];
            yield $name . '-map' => [$path, ['first' => 'value']];
            yield $name . '-integer-item' => [$path, [123]];
            yield $name . '-array-item' => [$path, [[]]];
            yield $name . '-empty-item' => [$path, ['']];
            yield $name . '-space-item' => [$path, ['invalid value']];
            yield $name . '-tab-item' => [$path, ["invalid\tvalue"]];
            yield $name . '-newline-item' => [$path, ["invalid\nvalue"]];
        }
    }

    public function testEmptyDebugAllowlistsPassDeclarativeValidation(): void
    {
        $http = self::defaults();
        $http['debug']['allowlist'] = [];
        $http['debug']['paths']['enabled'] = [];
        $http['debug']['config']['allowlist'] = [];

        self::assertTrue(self::validate($http)->isSuccess());
    }

    public function testDebugSemanticValidationRemainsOwnedByDebugGuard(): void
    {
        $http = self::defaults();
        $http['debug']['allowlist'] = ['invalid-ip', 'invalid-ip'];
        $http['debug']['token_sha256'] = 'invalid-digest';
        $http['debug']['paths']['enabled'] = ['headers', 'headers'];
        $http['debug']['config']['allowlist'] = ['http..factory'];

        self::assertTrue(self::validate($http)->isSuccess());
    }

    public function testFactoryChangeFlowsIntoCanonicalCompiledConfigAndContainerInputs(): void
    {
        $configBuilder = new CompiledConfigBuilder(new ArtifactEnvelopeFactory());
        $configPayloads = [];
        $descriptors = [];
        $compiledAliases = [];

        foreach (['nyholm', 'slim'] as $selection) {
            $http = self::defaults();
            $http['factory'] = $selection;
            self::assertTrue(self::validate($http)->isSuccess());
            $config = ['http' => $http];

            $envelope = $configBuilder->build([
                'config' => $config,
                'owners' => [],
                'sources' => [],
                'envOverlayMappings' => [],
                'configSourceFiles' => [],
                'validation' => ConfigValidationResult::success(),
                'validationSubjects' => ['validated' => [], 'unvalidated' => []],
            ], \str_repeat('a', 64), 'test');

            new ArtifactSchemaValidator()->validate($envelope);

            self::assertSame('test', $envelope['payload']['appEnv']);
            self::assertEquals($http, $envelope['payload']['config']['http']);

            $configPayloads[$selection] = $envelope['payload']['config'];

            $builder = new ContainerDefinitionBuilder();
            new HttpServiceProvider()->define($builder, new ContainerDefinitionContext($config));
            $set = $builder->build();
            $descriptors[$selection] = $set->toDescriptorStream();
            $compiledAliases[$selection] = [];
            foreach ($descriptors[$selection] as $operation) {
                if (($operation['kind'] ?? null) === 'alias') {
                    $compiledAliases[$selection][$operation['alias']] = $operation['serviceId'];
                }
            }
        }

        self::assertSame('nyholm', $configPayloads['nyholm']['http']['factory']);
        self::assertSame('slim', $configPayloads['slim']['http']['factory']);
        self::assertNotSame($configPayloads['nyholm'], $configPayloads['slim']);
        self::assertNotSame($descriptors['nyholm'], $descriptors['slim']);
        self::assertNotSame(
            $compiledAliases['nyholm'][ResponseFactoryInterface::class],
            $compiledAliases['slim'][ResponseFactoryInterface::class],
        );
    }

    /** @return array<string, mixed> */
    private static function defaults(): array
    {
        return require __DIR__ . '/../../config/http.php';
    }

    /** @return array<string, mixed> */
    private static function rules(): array
    {
        return require __DIR__ . '/../../config/rules.php';
    }

    /** @param array<string, mixed> $http */
    private static function validate(array $http): ConfigValidationResult
    {
        $ruleset = ConfigRuleset::fromArray('http', self::rules());

        return new ConfigValidator()->validate(['http' => $http], [$ruleset]);
    }

    /** @param array<array-key, mixed> $values */
    private static function assertNoReservedDirectives(array $values): void
    {
        foreach ($values as $key => $value) {
            if (\is_string($key)) {
                self::assertFalse(\str_starts_with($key, '@'));
            }
            if (\is_array($value)) {
                self::assertNoReservedDirectives($value);
            }
        }
    }
}
