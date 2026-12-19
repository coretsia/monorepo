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

namespace Coretsia\Platform\Http\Provider;

use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Runtime\RuntimeDiagnosticsInput;
use Coretsia\Platform\Http\Cors\CorsPolicy;
use Coretsia\Platform\Http\Debug\DebugGuard;
use Coretsia\Platform\Http\HttpsRedirect\HttpsRedirectPolicy;
use Coretsia\Platform\Http\MethodOverride\MethodOverridePolicy;
use Coretsia\Platform\Http\Middleware\HttpMiddlewareStackBuilder;
use Coretsia\Platform\Http\Middleware\Pipeline;
use Coretsia\Platform\Http\Negotiation\ContentNegotiationPolicy;
use Coretsia\Platform\Http\Proxy\TrustedProxyPolicy;
use Coretsia\Platform\Http\SecurityHeaders\SecurityHeadersPolicy;
use Psr\Container\ContainerInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Stateless canonical HTTP service construction helper.
 *
 * Resolves exactly the service IDs selected by HttpMiddlewareStackBuilder
 * through the final effective container. No secondary autowiring, definition
 * inspection, registry, caching or request-local state is introduced.
 *
 * @internal
 */
final class HttpServiceFactory
{
    public static function pipeline(
        ContainerInterface $container,
        ConfigRepositoryInterface $config,
        HttpMiddlewareStackBuilder $stack,
        RequestHandlerInterface $terminal,
        ModulePlan $modulePlan,
    ): Pipeline {
        $root = $config->get('http');
        if (!\is_array($root)) {
            throw new \InvalidArgumentException('http-config-invalid');
        }

        $serviceIds = $stack->build($root);
        $httpAppEnabled = $modulePlan->hasEnabledModule('platform.http-app');

        $hasRouter = \in_array(HttpMiddlewareStackBuilder::APP_ROUTER_SERVICE_ID, $serviceIds, true);
        $hasDispatch = \in_array(HttpMiddlewareStackBuilder::APP_DISPATCH_SERVICE_ID, $serviceIds, true);
        if ($hasRouter !== $httpAppEnabled || $hasDispatch !== $httpAppEnabled) {
            throw new \InvalidArgumentException('http-middleware-app-dispatch-binding-invalid');
        }

        if ($httpAppEnabled && ($serviceIds[0] ?? null) !== HttpMiddlewareStackBuilder::ERROR_BOUNDARY_SERVICE_ID) {
            throw new \InvalidArgumentException('http-middleware-app-error-boundary-invalid');
        }

        $middleware = Pipeline::resolveServices($container, $serviceIds);

        // Canonical role ids are also the exact cross-package runtime class names.
        // Validate the already resolved instances without another container lookup.
        foreach ($serviceIds as $index => $id) {
            $class = $middleware[$index]::class;
            if (
                ($id === HttpMiddlewareStackBuilder::APP_ROUTER_SERVICE_ID) !== ($class === HttpMiddlewareStackBuilder::APP_ROUTER_SERVICE_ID)
                || ($id === HttpMiddlewareStackBuilder::APP_DISPATCH_SERVICE_ID) !== ($class === HttpMiddlewareStackBuilder::APP_DISPATCH_SERVICE_ID)
            ) {
                throw new \InvalidArgumentException('http-middleware-app-dispatch-binding-invalid');
            }

            if (
                $httpAppEnabled
                && ($id === HttpMiddlewareStackBuilder::ERROR_BOUNDARY_SERVICE_ID) !== ($class === HttpMiddlewareStackBuilder::ERROR_BOUNDARY_SERVICE_ID)
            ) {
                throw new \InvalidArgumentException('http-middleware-app-error-boundary-invalid');
            }
        }

        return new Pipeline(
            $middleware,
            $terminal,
            $httpAppEnabled,
            $httpAppEnabled ? ['coretsia.http_app.route_dispatch'] : [],
            $httpAppEnabled,
        );
    }

    public static function corsPolicy(
        ConfigRepositoryInterface $config,
    ): CorsPolicy {
        $root = $config->get('http');
        if (!\is_array($root)) {
            throw new \InvalidArgumentException('http-config-invalid');
        }

        $values = self::section($root, 'cors');

        return new CorsPolicy(
            self::boolean($values, 'enabled'),
            self::list($values, 'allowed_origins'),
            self::list($values, 'allowed_methods'),
            self::list($values, 'allowed_headers'),
            self::list($values, 'exposed_headers'),
            self::boolean($values, 'allow_credentials'),
            self::integer($values, 'max_age'),
        );
    }

    public static function methodOverridePolicy(
        ConfigRepositoryInterface $config,
    ): MethodOverridePolicy {
        $root = $config->get('http');
        if (!\is_array($root)) {
            throw new \InvalidArgumentException('http-config-invalid');
        }

        $values = self::section($root, 'method_override');

        return new MethodOverridePolicy(
            self::boolean($values, 'enabled'),
            self::boolean($values, 'allow_from_headers'),
            self::boolean($values, 'allow_from_query'),
            self::boolean($values, 'only_if_original_post'),
            self::list($values, 'allowed_methods'),
            self::string($values, 'param_name'),
            self::string($values, 'header_name'),
        );
    }

    public static function contentNegotiationPolicy(
        ConfigRepositoryInterface $config,
    ): ContentNegotiationPolicy {
        $root = $config->get('http');
        if (!\is_array($root)) {
            throw new \InvalidArgumentException('http-config-invalid');
        }

        $values = self::section($root, 'negotiation');

        return new ContentNegotiationPolicy(
            self::boolean($values, 'enabled'),
            self::list($values, 'supported'),
            self::string($values, 'default'),
            self::boolean($values, 'allow_query_param'),
            self::string($values, 'query_param_name'),
            self::boolean($values, 'strict_accept'),
        );
    }

    public static function securityHeaders(
        ConfigRepositoryInterface $config,
    ): SecurityHeadersPolicy {
        $root = $config->get('http');
        if (!\is_array($root)) {
            throw new \InvalidArgumentException('http-config-invalid');
        }

        $values = self::section($root, 'security_headers');

        return new SecurityHeadersPolicy(
            self::boolean($values, 'enabled'),
            self::string($values, 'x_content_type_options'),
            self::string($values, 'x_frame_options'),
            self::string($values, 'referrer_policy'),
            self::string($values, 'permissions_policy'),
            self::string($values, 'csp'),
        );
    }

    public static function httpsRedirect(
        ConfigRepositoryInterface $config,
    ): HttpsRedirectPolicy {
        $root = $config->get('http');
        if (!\is_array($root)) {
            throw new \InvalidArgumentException('http-config-invalid');
        }

        $values = self::section($root, 'https_redirect');

        return new HttpsRedirectPolicy(
            self::boolean($values, 'enabled'),
            self::integer($values, 'status'),
            self::list($values, 'allow_methods'),
            self::string($values, 'target_authority'),
        );
    }

    public static function trustedProxy(
        ConfigRepositoryInterface $config,
    ): TrustedProxyPolicy {
        $root = $config->get('http');
        if (!\is_array($root)) {
            throw new \InvalidArgumentException('http-config-invalid');
        }

        $values = self::section($root, 'proxy');

        return new TrustedProxyPolicy(
            self::list($values, 'trusted_proxies'),
        );
    }

    public static function debugGuard(
        ConfigRepositoryInterface $config,
        RuntimeDiagnosticsInput $runtime,
        ModulePlan $modulePlan,
        TrustedProxyPolicy $trustedProxy,
    ): DebugGuard {
        $root = $config->get('http');
        if (!\is_array($root)) {
            throw new \InvalidArgumentException('http-config-invalid');
        }

        $values = self::section($root, 'debug');
        $endpoints = self::section($values, 'endpoints');
        $paths = self::section($values, 'paths');
        $configPolicy = self::section($values, 'config');
        $proxy = self::section($root, 'proxy');

        return new DebugGuard(
            $runtime,
            $modulePlan,
            $trustedProxy,
            self::boolean($proxy, 'enabled'),
            self::boolean($endpoints, 'enabled'),
            self::list($values, 'allowlist'),
            self::string($values, 'token_sha256'),
            self::list($paths, 'enabled'),
            self::list($configPolicy, 'allowlist'),
        );
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public static function section(array $values, string $key): array
    {
        $value = $values[$key] ?? null;
        if (!\is_array($value) || ($value !== [] && \array_is_list($value))) {
            throw new \InvalidArgumentException('http-config-invalid');
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $values
     */
    public static function boolean(array $values, string $key): bool
    {
        $value = $values[$key] ?? null;
        if (!\is_bool($value)) {
            throw new \InvalidArgumentException('http-config-invalid');
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $values
     */
    public static function integer(array $values, string $key): int
    {
        $value = $values[$key] ?? null;
        if (!\is_int($value)) {
            throw new \InvalidArgumentException('http-config-invalid');
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $values
     */
    public static function string(array $values, string $key): string
    {
        $value = $values[$key] ?? null;
        if (!\is_string($value)) {
            throw new \InvalidArgumentException('http-config-invalid');
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $values
     * @return list<mixed>
     */
    public static function list(array $values, string $key): array
    {
        $value = $values[$key] ?? null;
        if (!\is_array($value) || !\array_is_list($value)) {
            throw new \InvalidArgumentException('http-config-invalid');
        }

        return $value;
    }
}
