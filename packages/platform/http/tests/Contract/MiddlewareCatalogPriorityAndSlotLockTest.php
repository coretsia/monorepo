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

use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Platform\Http\Maintenance\MaintenanceMiddleware;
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
use Coretsia\Platform\Http\Provider\HttpServiceProvider;
use Coretsia\Platform\HttpApp\Provider\HttpAppServiceProvider;
use Coretsia\Platform\Redaction\Provider\RedactionServiceProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\MiddlewareInterface;

final class MiddlewareCatalogPriorityAndSlotLockTest extends TestCase
{
    private const string PROBLEM_DETAILS = 'Coretsia\\Platform\\ProblemDetails\\Http\\Middleware\\HttpErrorHandlingMiddleware';
    private const string APP_ROUTER = 'Coretsia\\Platform\\HttpApp\\Middleware\\RouterMiddleware';
    private const string APP_DISPATCH = 'Coretsia\\Platform\\HttpApp\\Middleware\\ActionDispatchMiddleware';
    private const string EARLY_RATE_LIMIT = 'Coretsia\\Platform\\Http\\Middleware\\EarlyRateLimitMiddleware';

    /** @var array<string, array{priority: int, meta: array<string, string>}> */
    private const array BASELINE = [
        TraceContextMiddleware::class => ['priority' => 940, 'meta' => ['toggle' => 'http.tracing.enabled']],
        MaintenanceMiddleware::class => ['priority' => 910, 'meta' => ['toggle' => 'http.maintenance.enabled']],
        TrustedProxyMiddleware::class => ['priority' => 890, 'meta' => ['toggle' => 'http.proxy.enabled']],
        RequestContextMiddleware::class => ['priority' => 880, 'meta' => ['toggle' => 'http.context.enrich.enabled']],
        TrustedHostMiddleware::class => ['priority' => 870, 'meta' => ['toggle' => 'http.hosts.enabled']],
        HttpsRedirectMiddleware::class => ['priority' => 860, 'meta' => ['toggle' => 'http.https_redirect.enabled']],
        CorsMiddleware::class => ['priority' => 850, 'meta' => ['toggle' => 'http.cors.enabled']],
        RequestBodySizeLimitMiddleware::class => ['priority' => 840, 'meta' => []],
        MethodOverrideMiddleware::class => ['priority' => 830, 'meta' => ['toggle' => 'http.method_override.enabled']],
        ContentNegotiationMiddleware::class => ['priority' => 820, 'meta' => ['toggle' => 'http.negotiation.enabled']],
        JsonBodyParserMiddleware::class => ['priority' => 810, 'meta' => ['toggle' => 'http.request.json.enabled']],
        FormBodyParserMiddleware::class => ['priority' => 800, 'meta' => ['toggle' => 'http.request.form.enabled']],
    ];

    public function testPackageContributesOnlyTwelveCurrentMiddlewareAtExactCanonicalPriorities(): void
    {
        $operations = self::definitions();
        $actual = [];
        $httpTags = self::httpTags();
        foreach ($operations as $operation) {
            if (($operation['kind'] ?? null) !== 'tag') {
                continue;
            }
            $tag = $operation['tag'];
            if (!\in_array($tag, $httpTags, true)) {
                continue;
            }
            self::assertSame(ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE, $tag);
            $id = $operation['serviceId'];
            self::assertArrayNotHasKey($id, $actual);
            $actual[$id] = ['priority' => $operation['priority'], 'meta' => $operation['meta']];
        }

        $expected = self::BASELINE;
        \ksort($expected);
        \ksort($actual);
        self::assertSame($expected, $actual);
        self::assertCount(12, $actual);

        $priorities = \array_column($actual, 'priority');
        self::assertCount(\count($priorities), \array_unique($priorities));

        self::assertSame(
            ['priority' => 800, 'meta' => ['toggle' => 'http.request.form.enabled']],
            $actual[FormBodyParserMiddleware::class],
        );
        self::assertSame(
            ['priority' => 850, 'meta' => ['toggle' => 'http.cors.enabled']],
            $actual[CorsMiddleware::class],
        );
        self::assertArrayNotHasKey(self::PROBLEM_DETAILS, $actual);
        self::assertArrayNotHasKey(
            'Coretsia\\Platform\\Http\\Middleware\\SecurityHeadersMiddleware',
            $actual,
        );

        $defaultTags = new TagRegistry();
        foreach ($operations as $operation) {
            if (
                ($operation['kind'] ?? null) === 'tag'
                && $operation['tag'] === ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE
            ) {
                $defaultTags->add(
                    $operation['tag'],
                    $operation['serviceId'],
                    $operation['priority'],
                    $operation['meta'],
                );
            }
        }

        $defaultEffective = new HttpMiddlewareStackBuilder($defaultTags)->build(
            require __DIR__ . '/../../config/http.php',
        );
        self::assertCount(5, $defaultEffective);
        self::assertNotContains(CorsMiddleware::class, $defaultEffective);
        self::assertNotContains(MethodOverrideMiddleware::class, $defaultEffective);
        self::assertNotContains(ContentNegotiationMiddleware::class, $defaultEffective);
        self::assertNotContains(FormBodyParserMiddleware::class, $defaultEffective);

        $registered = [];
        foreach ($operations as $operation) {
            if (!\in_array($operation['kind'] ?? null, [
                'service.class',
                'service.factory.class-method',
                'service.factory.service-method',
            ], true)) {
                continue;
            }

            $id = $operation['id'] ?? null;
            if (
                \is_string($id)
                && (
                    \str_starts_with($id, 'Coretsia\\Platform\\Http\\Middleware\\')
                    || (
                        \str_starts_with($id, 'Coretsia\\Platform\\Http\\Maintenance\\')
                        && \is_subclass_of($id, MiddlewareInterface::class)
                    )
                )
            ) {
                $registered[] = $id;
            }
        }

        self::assertEqualsCanonicalizing([
            HttpMiddlewareStackBuilder::class,
            Pipeline::class,
            ...\array_keys(self::BASELINE),
        ], $registered);

        self::assertNotContains(self::EARLY_RATE_LIMIT, $registered);

        $corsMiddlewareServices = [];
        foreach ($operations as $operation) {
            if (!\in_array($operation['kind'] ?? null, [
                'service.class',
                'service.factory.class-method',
                'service.factory.service-method',
            ], true)) {
                continue;
            }

            $id = $operation['id'] ?? null;
            if (
                \is_string($id)
                && \str_contains($id, 'Cors')
                && (
                    \str_contains($id, 'Middleware')
                    || \str_contains($id, 'Finalizer')
                )
            ) {
                $corsMiddlewareServices[] = $id;
            }
        }

        self::assertSame([CorsMiddleware::class], $corsMiddlewareServices);
    }

    public function testTagRegistryPriorityAndServiceIdentityRemainTheOnlyOrderingAuthority(): void
    {
        $tags = new TagRegistry();
        $tag = ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE;
        $tags->add($tag, 'App\\Zeta', 700);
        $tags->add($tag, 'App\\Alpha', 700);
        foreach (self::BASELINE as $id => $descriptor) {
            $tags->add($tag, $id, $descriptor['priority'], $descriptor['meta']);
        }
        $tags->add($tag, self::EARLY_RATE_LIMIT, 790); // Future-only reservation.
        $tags->add($tag, TraceContextMiddleware::class, 999); // First tag registration wins.

        $ordered = \array_map(static fn ($entry): string => $entry->id(), $tags->all($tag));
        self::assertSame([
            TraceContextMiddleware::class,
            MaintenanceMiddleware::class,
            TrustedProxyMiddleware::class,
            RequestContextMiddleware::class,
            TrustedHostMiddleware::class,
            HttpsRedirectMiddleware::class,
            CorsMiddleware::class,
            RequestBodySizeLimitMiddleware::class,
            MethodOverrideMiddleware::class,
            ContentNegotiationMiddleware::class,
            JsonBodyParserMiddleware::class,
            FormBodyParserMiddleware::class,
            self::EARLY_RATE_LIMIT,
            'App\\Alpha',
            'App\\Zeta',
        ], $ordered);

        $http = require __DIR__ . '/../../config/http.php';
        $http['maintenance']['enabled'] = true;
        $http['proxy']['enabled'] = true;
        $http['hosts']['enabled'] = true;
        $http['https_redirect']['enabled'] = true;
        $http['https_redirect']['target_authority'] = 'example.test';
        $http['cors']['enabled'] = true;
        $http['method_override']['enabled'] = true;
        $http['negotiation']['enabled'] = true;
        $http['request']['form']['enabled'] = true;

        $stack = new HttpMiddlewareStackBuilder($tags);
        self::assertSame($ordered, $stack->build($http));

        $http['maintenance']['enabled'] = false;

        self::assertSame(
            \array_values(
                \array_filter(
                    $ordered,
                    static fn (string $id): bool => $id !== MaintenanceMiddleware::class,
                ),
            ),
            $stack->build($http),
        );

        $http['maintenance']['enabled'] = true;

        self::assertSame($ordered, $stack->build($http));

        $http['https_redirect']['enabled'] = false;

        self::assertSame(
            \array_values(
                \array_filter(
                    $ordered,
                    static fn (string $id): bool => $id !== HttpsRedirectMiddleware::class,
                ),
            ),
            $stack->build($http),
        );

        $http['https_redirect']['enabled'] = true;
        $http['cors']['enabled'] = false;

        self::assertSame(
            \array_values(
                \array_filter(
                    $ordered,
                    static fn (string $id): bool => $id !== CorsMiddleware::class,
                ),
            ),
            $stack->build($http),
        );

        $http['cors']['enabled'] = true;
        $http['method_override']['enabled'] = false;

        self::assertSame(
            \array_values(
                \array_filter(
                    $ordered,
                    static fn (string $id): bool => $id !== MethodOverrideMiddleware::class,
                ),
            ),
            $stack->build($http),
        );

        $http['method_override']['enabled'] = true;

        self::assertSame($ordered, $stack->build($http));

        $http['negotiation']['enabled'] = false;
        $withoutNegotiation = \array_values(
            \array_filter(
                $ordered,
                static fn (string $id): bool => $id !== ContentNegotiationMiddleware::class,
            ),
        );

        self::assertSame($withoutNegotiation, $stack->build($http));

        $http['middleware']['system_pre'] = [ContentNegotiationMiddleware::class];

        self::assertSame(
            [...$withoutNegotiation, ContentNegotiationMiddleware::class],
            $stack->build($http),
        );

        $http['negotiation']['enabled'] = true;

        self::assertSame($ordered, $stack->build($http));

        $http['middleware']['system_pre'] = [];

        $http['request']['form']['enabled'] = false;

        self::assertSame(
            \array_values(
                \array_filter(
                    $ordered,
                    static fn (string $id): bool => $id !== FormBodyParserMiddleware::class,
                ),
            ),
            $stack->build($http),
        );

        $http['request']['form']['enabled'] = true;

        self::assertSame($ordered, $stack->build($http));
    }

    public function testExternallySelectedProblemDetailsHasExclusiveOutermostPriority(): void
    {
        $tags = new TagRegistry();
        foreach (self::BASELINE as $id => $descriptor) {
            $tags->add(ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE, $id, $descriptor['priority'], $descriptor['meta']);
        }
        $tags->add(ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE, self::PROBLEM_DETAILS, 1000, []);
        $tags->add(ReservedTags::HTTP_MIDDLEWARE_SYSTEM_POST, 'App\\PostDecorator', 10);

        $http = require __DIR__ . '/../../config/http.php';
        $http['maintenance']['enabled'] = true;
        $http['proxy']['enabled'] = true;
        $http['hosts']['enabled'] = true;
        $http['https_redirect']['enabled'] = true;
        $http['https_redirect']['target_authority'] = 'example.test';
        $http['cors']['enabled'] = true;
        $http['method_override']['enabled'] = true;
        $http['negotiation']['enabled'] = true;
        $http['request']['form']['enabled'] = true;
        $effective = new HttpMiddlewareStackBuilder($tags)->build($http);

        self::assertSame(self::PROBLEM_DETAILS, $effective[0]);
        self::assertSame('App\\PostDecorator', $effective[1]);
        self::assertSame(
            [self::PROBLEM_DETAILS, 'App\\PostDecorator', ...\array_keys(self::BASELINE)],
            $effective,
        );
        self::assertSame(self::PROBLEM_DETAILS, $tags->all(ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE)[0]->id());
    }

    public function testNonOwnerCannotOccupyTheReservedErrorBoundary(): void
    {
        $tags = new TagRegistry();
        $tags->add(ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE, 'App\\NotErrorBoundary', 1000, []);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('http-middleware-error-boundary-invalid');
        new HttpMiddlewareStackBuilder($tags)->build(require __DIR__ . '/../../config/http.php');
    }

    public function testHttpAppContributesTheExactCanonicalPairAndDispatchIsFinal(): void
    {
        $builder = new ContainerDefinitionBuilder();
        new HttpAppServiceProvider()->define($builder, new ContainerDefinitionContext([
            'http_app' => require __DIR__ . '/../../../http-app/config/http_app.php',
        ]));
        $actual = [];
        $tags = new TagRegistry();
        foreach ($builder->build()->toDescriptorStream() as $operation) {
            if (($operation['kind'] ?? null) !== 'tag' || !\in_array($operation['tag'], self::httpTags(), true)) {
                continue;
            }
            $actual[] = [$operation['serviceId'], $operation['tag'], $operation['priority'], $operation['meta']];
            $tags->add($operation['tag'], $operation['serviceId'], $operation['priority'], $operation['meta']);
        }
        self::assertSame([
            [self::APP_ROUTER, ReservedTags::HTTP_MIDDLEWARE_APP, 100, []],
            [self::APP_DISPATCH, ReservedTags::HTTP_MIDDLEWARE_ROUTE, -1000, []],
        ], $actual);
        $tags->add(ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE, self::PROBLEM_DETAILS, 1000, []);
        $tags->add(ReservedTags::HTTP_MIDDLEWARE_ROUTE, 'App\\OrdinaryRoute', -1001, []);
        $http = require __DIR__ . '/../../config/http.php';
        $http['middleware']['route'] = ['App\\ManualRoute'];
        self::assertSame([
            self::PROBLEM_DETAILS,
            self::APP_ROUTER,
            'App\\OrdinaryRoute',
            'App\\ManualRoute',
            self::APP_DISPATCH,
        ], new HttpMiddlewareStackBuilder($tags)->build($http));
    }

    public function testIncompleteHttpAppPairIsRejected(): void
    {
        foreach (
            [
                [self::APP_ROUTER, ReservedTags::HTTP_MIDDLEWARE_APP, 100],
                [self::APP_DISPATCH, ReservedTags::HTTP_MIDDLEWARE_ROUTE, -1000],
            ] as [$id, $tag, $priority]
        ) {
            $tags = new TagRegistry();
            $tags->add($tag, $id, $priority, []);
            self::assertStackRejected(
                $tags,
                require __DIR__ . '/../../config/http.php',
                'http-middleware-app-dispatch-pair-invalid',
            );
        }
    }

    public function testMalformedCanonicalHttpAppRolesFailBeforeGenericValidation(): void
    {
        foreach (
            [
                [self::APP_ROUTER, ReservedTags::HTTP_MIDDLEWARE_APP, 100],
                [self::APP_DISPATCH, ReservedTags::HTTP_MIDDLEWARE_ROUTE, -1000],
            ] as [$id, $canonicalTag, $priority]
        ) {
            $invalid = [
                [$canonicalTag, $priority - 1, []],
                [$canonicalTag, $priority + 1, []],
                [$canonicalTag, $priority, ['toggle' => 'http.metrics.enabled']],
                [$canonicalTag, $priority, ['toggle' => false]],
                [$canonicalTag, $priority, ['unknown' => 'value']],
                [ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE, 1000, []],
                [ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE, 1001, ['unknown' => 'value']],
            ];
            foreach (self::httpTags() as $tag) {
                if ($tag !== $canonicalTag) {
                    $invalid[] = [$tag, $priority, []];
                }
            }
            foreach ($invalid as [$tag, $invalidPriority, $metadata]) {
                $tags = new TagRegistry();
                $tags->add($tag, $id, $invalidPriority, $metadata);
                self::assertStackRejected(
                    $tags,
                    require __DIR__ . '/../../config/http.php',
                    'http-middleware-app-dispatch-invalid',
                );
            }
            $http = require __DIR__ . '/../../config/http.php';
            foreach (\array_keys($http['middleware']) as $slot) {
                $manual = $http;
                $manual['middleware'][$slot] = [$id];
                self::assertStackRejected(new TagRegistry(), $manual, 'http-middleware-app-dispatch-invalid');
            }
        }
    }

    public function testOrdinaryAndProblemDetailsValidationKeepTheirExistingReasons(): void
    {
        $http = require __DIR__ . '/../../config/http.php';
        $tags = new TagRegistry();
        $tags->add(ReservedTags::HTTP_MIDDLEWARE_APP, 'App\\Ordinary', 100, ['unknown' => 'value']);
        self::assertStackRejected($tags, $http, 'http-middleware-tag-meta-invalid');

        $tags = new TagRegistry();
        $tags->add(ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE, self::PROBLEM_DETAILS, 999, []);
        self::assertStackRejected($tags, $http, 'http-middleware-error-boundary-invalid');
    }

    /** @param array<string, mixed> $http */
    private static function assertStackRejected(TagRegistry $tags, array $http, string $reason): void
    {
        try {
            new HttpMiddlewareStackBuilder($tags)->build($http);
            self::fail('Expected middleware composition rejection.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame($reason, $exception->getMessage());
        }
    }

    /** @return list<array<string, mixed>> */
    private static function definitions(): array
    {
        $http = require __DIR__ . '/../../config/http.php';
        $builder = new ContainerDefinitionBuilder();
        $context = new ContainerDefinitionContext(['http' => $http]);
        new RedactionServiceProvider()->define($builder, $context);
        new HttpServiceProvider()->define($builder, $context);

        return $builder->build()->toDescriptorStream();
    }

    /** @return list<string> */
    private static function httpTags(): array
    {
        return [
            ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE,
            ReservedTags::HTTP_MIDDLEWARE_SYSTEM,
            ReservedTags::HTTP_MIDDLEWARE_SYSTEM_POST,
            ReservedTags::HTTP_MIDDLEWARE_APP_PRE,
            ReservedTags::HTTP_MIDDLEWARE_APP,
            ReservedTags::HTTP_MIDDLEWARE_APP_POST,
            ReservedTags::HTTP_MIDDLEWARE_ROUTE_PRE,
            ReservedTags::HTTP_MIDDLEWARE_ROUTE,
            ReservedTags::HTTP_MIDDLEWARE_ROUTE_POST,
        ];
    }
}
