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
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Config\ConfigValidator;
use Coretsia\Platform\Http\Middleware\HttpMiddlewareStackBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HttpMiddlewareTagMetadataContractTest extends TestCase
{
    public function testEmptyMetadataIsUnconditionalEvenWhenUnrelatedToggleIsFalse(): void
    {
        $http = self::defaults();
        $http['tracing']['enabled'] = false;
        $tags = new TagRegistry();
        $tags->add(ReservedTags::HTTP_MIDDLEWARE_SYSTEM, 'App\\UnconditionalMiddleware', 42, []);

        self::assertSame(['App\\UnconditionalMiddleware'], new HttpMiddlewareStackBuilder($tags)->build($http));
    }

    #[DataProvider('canonicalToggles')]
    public function testCanonicalBooleanToggleControlsParticipation(string $key): void
    {
        $http = self::defaults();
        $tags = new TagRegistry();
        $tags->add(ReservedTags::HTTP_MIDDLEWARE_APP, 'App\\ConditionalMiddleware', 10, ['toggle' => $key]);

        self::setToggle($http, $key, true);
        self::assertSame(['App\\ConditionalMiddleware'], new HttpMiddlewareStackBuilder($tags)->build($http));
        self::setToggle($http, $key, false);
        self::assertSame([], new HttpMiddlewareStackBuilder($tags)->build($http));
        self::assertTrue(self::validate($http));
    }

    /** @return iterable<string, array{string}> */
    public static function canonicalToggles(): iterable
    {
        foreach (
            [
                'http.correlation.enabled',
                'http.tracing.enabled',
                'http.metrics.enabled',
                'http.access_log.enabled',
                'http.maintenance.enabled',
                'http.proxy.enabled',
                'http.context.enrich.enabled',
                'http.hosts.enabled',
                'http.https_redirect.enabled',
                'http.cors.enabled',
                'http.method_override.enabled',
                'http.negotiation.enabled',
                'http.request.json.enabled',
                'http.request.form.enabled',
            ] as $key
        ) {
            yield $key => [$key];
        }
    }

    #[DataProvider('invalidMetadata')]
    public function testUnsupportedMetadataFailsClosed(array $metadata): void
    {
        $tags = new TagRegistry();
        $tags->add(ReservedTags::HTTP_MIDDLEWARE_APP, 'App\\InvalidMetadata', 15, $metadata);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('http-middleware-tag-meta-invalid');
        new HttpMiddlewareStackBuilder($tags)->build(self::defaults());
    }

    /** @return iterable<string, array{array<array-key, mixed>}> */
    public static function invalidMetadata(): iterable
    {
        yield 'unknown-key' => [['feature' => true]];
        yield 'mixed-toggle-and-priority' => [['toggle' => 'http.tracing.enabled', 'priority' => 900]];
        yield 'numeric-toggle' => [['toggle' => 1]];
        yield 'empty-toggle' => [['toggle' => '']];
        yield 'unknown-path' => [['toggle' => 'http.request.unknown.enabled']];
        yield 'security-headers-not-middleware' => [['toggle' => 'http.security_headers.enabled']];
        yield 'maintenance-retry-after-not-toggle' => [['toggle' => 'http.maintenance.retry_after_default_seconds']];
        yield 'form-max-fields-not-toggle' => [['toggle' => 'http.request.form.max_fields']];
        yield 'form-max-depth-not-toggle' => [['toggle' => 'http.request.form.max_depth']];
        yield 'cors-origins-not-toggle' => [['toggle' => 'http.cors.allowed_origins']];
        yield 'cors-methods-not-toggle' => [['toggle' => 'http.cors.allowed_methods']];
        yield 'cors-headers-not-toggle' => [['toggle' => 'http.cors.allowed_headers']];
        yield 'cors-exposed-headers-not-toggle' => [['toggle' => 'http.cors.exposed_headers']];
        yield 'cors-credentials-not-toggle' => [['toggle' => 'http.cors.allow_credentials']];
        yield 'cors-max-age-not-toggle' => [['toggle' => 'http.cors.max_age']];
        yield 'method-override-header-source-not-toggle' => [['toggle' => 'http.method_override.allow_from_headers']];
        yield 'method-override-query-source-not-toggle' => [['toggle' => 'http.method_override.allow_from_query']];
        yield 'method-override-original-post-not-toggle' => [['toggle' => 'http.method_override.only_if_original_post']];
        yield 'method-override-methods-not-toggle' => [['toggle' => 'http.method_override.allowed_methods']];
        yield 'method-override-param-name-not-toggle' => [['toggle' => 'http.method_override.param_name']];
        yield 'method-override-header-name-not-toggle' => [['toggle' => 'http.method_override.header_name']];
        yield 'method-override-short-path' => [['toggle' => 'http.method_override']];
        yield 'negotiation-supported-not-toggle' => [['toggle' => 'http.negotiation.supported']];
        yield 'negotiation-default-not-toggle' => [['toggle' => 'http.negotiation.default']];
        yield 'negotiation-query-source-not-toggle' => [['toggle' => 'http.negotiation.allow_query_param']];
        yield 'negotiation-param-name-not-toggle' => [['toggle' => 'http.negotiation.query_param_name']];
        yield 'negotiation-strict-accept-not-toggle' => [['toggle' => 'http.negotiation.strict_accept']];
        yield 'negotiation-short-path' => [['toggle' => 'http.negotiation']];
        yield 'short-path' => [['toggle' => 'http.tracing']];
        yield 'different-case' => [['toggle' => 'http.Tracing.enabled']];
        yield 'null-toggle' => [['toggle' => null]];
    }

    public function testFoundationRejectsNonMapMetadataBeforeHttpStackAssembly(): void
    {
        $tags = new TagRegistry();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('tagged-service-meta-key-must-be-string');
        $tags->add(ReservedTags::HTTP_MIDDLEWARE_APP, 'App\\BadMetadata', 15, [
            0 => 'http.tracing.enabled',
        ]);
    }

    public function testMalformedEffectiveToggleFailsClosedWithoutCoercion(): void
    {
        $http = self::defaults();
        $http['tracing']['enabled'] = 'false';
        self::assertFalse(self::validate($http));

        $tags = new TagRegistry();
        $tags->add(ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE, 'App\\Trace', 930, [
            'toggle' => 'http.tracing.enabled',
        ]);
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('http-middleware-toggle-invalid');
        new HttpMiddlewareStackBuilder($tags)->build($http);
    }

    #[DataProvider('malformedPolicyToggleSections')]
    public function testMalformedEffectivePolicyToggleSectionsFailClosed(
        string $toggle,
        string $section,
        bool $present,
        mixed $value,
    ): void {
        $http = self::defaults();

        if ($section === 'request.form') {
            if ($present) {
                $http['request']['form'] = $value;
            } else {
                unset($http['request']['form']);
            }
        } elseif ($present) {
            $http[$section] = $value;
        } else {
            unset($http[$section]);
        }

        self::assertFalse(self::validate($http));

        $tags = new TagRegistry();
        $tags->add(
            ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE,
            'App\\InvalidToggle',
            850,
            ['toggle' => $toggle],
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('http-middleware-toggle-invalid');

        new HttpMiddlewareStackBuilder($tags)->build($http);
    }

    /** @return iterable<string, array{string, string, bool, mixed}> */
    public static function malformedPolicyToggleSections(): iterable
    {
        foreach (
            [
                'http.cors.enabled' => 'cors',
                'http.method_override.enabled' => 'method_override',
                'http.negotiation.enabled' => 'negotiation',
                'http.request.form.enabled' => 'request.form',
            ] as $toggle => $section
        ) {
            foreach (
                [
                    'missing-section' => [false, null],
                    'null-section' => [true, null],
                    'boolean-section' => [true, false],
                    'string-section' => [true, 'enabled'],
                    'empty-section' => [true, []],
                    'list-section' => [true, [false]],
                ] as $name => [$present, $value]
            ) {
                yield $toggle . '-' . $name => [$toggle, $section, $present, $value];
            }
        }
    }

    #[DataProvider('invalidPolicyToggleConfigurations')]
    public function testInvalidEffectivePolicyTogglesFailClosed(
        string $toggle,
        string $section,
        bool $present,
        mixed $value,
    ): void {
        $http = self::defaults();

        if ($section === 'request.form') {
            if (!$present) {
                unset($http['request']['form']['enabled']);
            } else {
                $http['request']['form']['enabled'] = $value;
            }
        } elseif (!$present) {
            unset($http[$section]['enabled']);
        } else {
            $http[$section]['enabled'] = $value;
        }

        self::assertFalse(self::validate($http));

        $tags = new TagRegistry();
        $tags->add(
            ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE,
            'App\\InvalidToggle',
            850,
            ['toggle' => $toggle],
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('http-middleware-toggle-invalid');

        new HttpMiddlewareStackBuilder($tags)->build($http);
    }

    /** @return iterable<string, array{string, string, bool, mixed}> */
    public static function invalidPolicyToggleConfigurations(): iterable
    {
        foreach (
            [
                'http.cors.enabled' => 'cors',
                'http.method_override.enabled' => 'method_override',
                'http.negotiation.enabled' => 'negotiation',
                'http.request.form.enabled' => 'request.form',
            ] as $toggle => $sectionPath
        ) {
            yield $toggle . '-missing' => [$toggle, $sectionPath, false, null];

            foreach (self::invalidBooleanToggleValues() as $name => [$value]) {
                yield $toggle . '-' . $name => [$toggle, $sectionPath, true, $value];
            }
        }
    }

    #[DataProvider('invalidBooleanToggleValues')]
    public function testMalformedHttpsRedirectToggleFailsClosed(mixed $value): void
    {
        $http = self::defaults();
        $http['https_redirect']['enabled'] = $value;

        self::assertFalse(self::validate($http));

        $tags = new TagRegistry();
        $tags->add(ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE, 'App\\Redirect', 850, [
            'toggle' => 'http.https_redirect.enabled',
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('http-middleware-toggle-invalid');
        new HttpMiddlewareStackBuilder($tags)->build($http);
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidBooleanToggleValues(): iterable
    {
        yield 'true-string' => ['true'];
        yield 'false-string' => ['false'];
        yield 'integer-one' => [1];
        yield 'integer-zero' => [0];
        yield 'float' => [1.0];
        yield 'null' => [null];
        yield 'array' => [[]];
    }

    #[DataProvider('invalidMaintenanceToggleConfigurations')]
    public function testInvalidMaintenanceToggleFailsClosed(
        bool $present,
        mixed $maintenance,
    ): void {
        $http = self::defaults();

        if ($present) {
            $http['maintenance'] = $maintenance;
        } else {
            unset($http['maintenance']);
        }

        self::assertFalse(self::validate($http));

        $tags = new TagRegistry();
        $tags->add(
            ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE,
            'App\\Maintenance',
            900,
            ['toggle' => 'http.maintenance.enabled'],
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('http-middleware-toggle-invalid');

        new HttpMiddlewareStackBuilder($tags)->build($http);
    }

    /** @return iterable<string, array{bool, mixed}> */
    public static function invalidMaintenanceToggleConfigurations(): iterable
    {
        yield 'missing-map' => [false, null];
        yield 'missing-enabled' => [true, ['retry_after_default_seconds' => 60]];
        yield 'null-map' => [true, null];
        yield 'boolean-map' => [true, false];
        yield 'string-map' => [true, 'enabled'];
        yield 'empty-map' => [true, []];
        yield 'list-map' => [true, [true, 60]];

        foreach (self::invalidBooleanToggleValues() as $name => [$value]) {
            yield 'enabled-' . $name => [
                true,
                [
                    'enabled' => $value,
                    'retry_after_default_seconds' => 60,
                ],
            ];
        }
    }

    /** @return array<string, mixed> */
    private static function defaults(): array
    {
        return require __DIR__ . '/../../config/http.php';
    }

    /** @param array<string, mixed> $http */
    private static function setToggle(array &$http, string $key, bool $enabled): void
    {
        $parts = \explode('.', $key);
        \array_shift($parts);
        $value = &$http;
        foreach ($parts as $part) {
            $value = &$value[$part];
        }
        $value = $enabled;
        unset($value);
    }

    /** @param array<string, mixed> $http */
    private static function validate(array $http): bool
    {
        return new ConfigValidator()->validate(
            ['http' => $http],
            [ConfigRuleset::fromArray('http', require __DIR__ . '/../../config/rules.php')],
        )->isSuccess();
    }
}
