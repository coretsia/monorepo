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

namespace Coretsia\Platform\Http\Runtime;

use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Routing\RoutingArtifactReadinessInterface;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Runtime\Driver\RuntimeDriverContributions;
use Coretsia\Kernel\Runtime\Driver\RuntimeDriverResolver;
use Coretsia\Platform\Http\Exception\HttpFactoryReadinessException;
use Coretsia\Platform\Http\Exception\HttpRuntimeReadinessException;
use Coretsia\Platform\Http\Module\HttpModule;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;

/**
 * HTTP-owned entrypoint compatibility and effective runtime readiness boundary.
 *
 * The owning entrypoint supplies the already-selected runtime contributions
 * after canonical container composition and before HTTP runtime construction.
 * Kernel alone owns driver matrix validation. This is a supported HTTP
 * entrypoint integration API. Request-construction factory readiness is
 * checked separately by entrypoints that construct server requests.
 */
final readonly class HttpRuntimeEntrypointGuard
{
    /**
     * Fixed HTTP-owned mapping shared with declarative factory selection.
     *
     * @var array<string, array{response: string, stream: string, serverRequest: string, uri: string}>
     */
    public const array BUILTIN_FACTORY_CLASSES = [
        'nyholm' => [
            'response' => 'Nyholm\\Psr7\\Factory\\Psr17Factory',
            'stream' => 'Nyholm\\Psr7\\Factory\\Psr17Factory',
            'serverRequest' => 'Nyholm\\Psr7\\Factory\\Psr17Factory',
            'uri' => 'Nyholm\\Psr7\\Factory\\Psr17Factory',
        ],
        'guzzlehttp' => [
            'response' => 'GuzzleHttp\\Psr7\\HttpFactory',
            'stream' => 'GuzzleHttp\\Psr7\\HttpFactory',
            'serverRequest' => 'GuzzleHttp\\Psr7\\HttpFactory',
            'uri' => 'GuzzleHttp\\Psr7\\HttpFactory',
        ],
        'laminas' => [
            'response' => 'Laminas\\Diactoros\\ResponseFactory',
            'stream' => 'Laminas\\Diactoros\\StreamFactory',
            'serverRequest' => 'Laminas\\Diactoros\\ServerRequestFactory',
            'uri' => 'Laminas\\Diactoros\\UriFactory',
        ],
        'slim' => [
            'response' => 'Slim\\Psr7\\Factory\\ResponseFactory',
            'stream' => 'Slim\\Psr7\\Factory\\StreamFactory',
            'serverRequest' => 'Slim\\Psr7\\Factory\\ServerRequestFactory',
            'uri' => 'Slim\\Psr7\\Factory\\UriFactory',
        ],
    ];

    public function __construct(
        private RuntimeDriverResolver $runtimeDriverResolver,
    ) {
    }

    /**
     * Validates HTTP module, Kernel driver matrix, effective factories and
     * selected Routing artifact readiness.
     * No UnitOfWork, HTTP pipeline, transport, or factory fallback is started.
     */
    public function assertEntrypointAllowed(
        ConfigRepositoryInterface $config,
        ModulePlan $modulePlan,
        RuntimeDriverContributions $contributions,
        ContainerInterface $container,
    ): void {
        if (!$modulePlan->hasEnabledModule(HttpModule::MODULE_ID)) {
            throw HttpRuntimeReadinessException::moduleNotEnabled();
        }

        $this->runtimeDriverResolver->resolve($config, $contributions);

        self::assertFactoriesAllowed(
            $config,
            $container,
            [
                'response' => ResponseFactoryInterface::class,
                'stream' => StreamFactoryInterface::class,
            ],
        );

        if ($modulePlan->hasEnabledModule('platform.routing')) {
            try {
                $readiness = $container->get(RoutingArtifactReadinessInterface::class);
            } catch (\Throwable) {
                throw HttpRuntimeReadinessException::routingUnavailable();
            }

            if (!$readiness instanceof RoutingArtifactReadinessInterface) {
                throw HttpRuntimeReadinessException::routingInvalid();
            }

            try {
                $readiness->assertReady();
            } catch (\Throwable) {
                throw HttpRuntimeReadinessException::routingUnavailable();
            }
        }
    }

    /**
     * Validates the effective factories required to construct a server request.
     * Entrypoints receiving an already constructed request do not need this check.
     */
    public function assertServerRequestFactoriesAllowed(
        ConfigRepositoryInterface $config,
        ContainerInterface $container,
    ): void {
        self::assertFactoriesAllowed(
            $config,
            $container,
            [
                'serverRequest' => ServerRequestFactoryInterface::class,
                'uri' => UriFactoryInterface::class,
            ],
        );
    }

    /**
     * @param array<'response'|'stream'|'serverRequest'|'uri', class-string> $contracts
     */
    private static function assertFactoriesAllowed(
        ConfigRepositoryInterface $config,
        ContainerInterface $container,
        array $contracts,
    ): void {
        $selection = $config->get('http.factory');
        if (
            !\is_string($selection)
            || ($selection !== 'external' && !isset(self::BUILTIN_FACTORY_CLASSES[$selection]))
        ) {
            throw new \InvalidArgumentException('http-factory-selection-invalid');
        }

        $expected = self::BUILTIN_FACTORY_CLASSES[$selection] ?? null;

        if ($expected !== null) {
            foreach ($contracts as $role => $_contract) {
                if (!self::factoryClassExists($expected[$role])) {
                    throw HttpFactoryReadinessException::implementationUnavailable($selection);
                }
            }
        }

        // Presence is checked before resolution. A failure inside an existing
        // binding remains owned by the canonical container failure boundary.
        foreach ($contracts as $contract) {
            if (!$container->has($contract)) {
                throw HttpFactoryReadinessException::contractInvalid($selection);
            }
        }

        $factories = [];

        foreach ($contracts as $role => $contract) {
            $factory = $container->get($contract);

            if (!$factory instanceof $contract) {
                throw HttpFactoryReadinessException::contractInvalid($selection);
            }

            $factories[$role] = $factory;
        }

        if ($expected !== null) {
            foreach ($factories as $role => $factory) {
                if ($factory::class !== $expected[$role]) {
                    throw HttpFactoryReadinessException::selectionMismatch($selection);
                }
            }
        }
    }

    private static function factoryClassExists(string $factoryClass): bool
    {
        return \class_exists($factoryClass);
    }
}
