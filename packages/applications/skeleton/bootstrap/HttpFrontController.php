<?php

declare(strict_types=1);

/*
 * Coretsia Skeleton
 *
 * Project: Coretsia Skeleton
 * Authors: Vladyslav Mudrichenko and contributors
 * Copyright (c) 2026 Vladyslav Mudrichenko
 *
 * SPDX-FileCopyrightText: 2026 Vladyslav Mudrichenko
 * SPDX-License-Identifier: Apache-2.0
 *
 * For contributors list, see git history.
 * See LICENSE and NOTICE in the project root for full license information.
 */

namespace App\Bootstrap;

use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\ArtifactRuntimeBooter;
use Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver;
use Coretsia\Kernel\Boot\BootstrapInput;
use Coretsia\Kernel\Boot\Exception\ArtifactRuntimeBootException;
use Coretsia\Kernel\Boot\Exception\BootstrapException;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Runtime\Driver\HttpDriver;
use Coretsia\Kernel\Runtime\Driver\RuntimeDriverContributions;
use Coretsia\Kernel\Runtime\Exception\RuntimeDriverConflictException;
use Coretsia\Kernel\Runtime\Exception\RuntimeDriverInvalidConfigException;
use Coretsia\Platform\Http\Exception\HttpFactoryReadinessException;
use Coretsia\Platform\Http\Exception\HttpRuntimeReadinessException;
use Coretsia\Platform\Http\HttpKernelInterface;
use Coretsia\Platform\Http\Runtime\HttpRuntimeEntrypointGuard;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;

/**
 * Shared application-owned classic SAPI entrypoint for Web and API.
 *
 * Resolves the configured artifact runtime input before consuming one prepared
 * Kernel generation. Delegates readiness, request construction, HTTP execution,
 * and response emission to their existing owners.
 * Emergency presentation is restricted to failures outside a usable response.
 */
final class HttpFrontController
{
    private const int MAX_ERROR_HANDLER_UNWIND = 256;

    private function __construct()
    {
    }

    public static function run(string $applicationRoot, string $target): void
    {
        if ($target !== 'web' && $target !== 'api') {
            throw new \InvalidArgumentException('http-entrypoint-target-invalid');
        }

        require_once __DIR__ . '/StartupFailureResponder.php';

        $requestMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $requestMethod = \is_string($requestMethod) ? $requestMethod : '';

        if (!self::loadComposerAutoload($applicationRoot)) {
            StartupFailureResponder::emit(
                target: $target,
                reason: StartupFailureResponder::REASON_AUTOLOAD_UNAVAILABLE,
                requestMethod: $requestMethod,
                selection: null,
                committed: false,
            );

            return;
        }

        try {
            $runtimeInput = new ArtifactRuntimeInputResolver()->resolve(
                new BootstrapInput(
                    applicationRoot: $applicationRoot,
                    appTarget: AppTarget::from($target),
                ),
            );
        } catch (BootstrapException) {
            StartupFailureResponder::emit(
                target: $target,
                reason: StartupFailureResponder::REASON_BOOTSTRAP_INVALID,
                requestMethod: $requestMethod,
                selection: null,
                committed: false,
            );

            return;
        } catch (\Throwable) {
            self::infrastructureFailure($target, $requestMethod);

            return;
        }

        try {
            $container = new ArtifactRuntimeBooter()->boot($runtimeInput);
        } catch (ArtifactRuntimeBootException) {
            StartupFailureResponder::emit(
                target: $target,
                reason: StartupFailureResponder::REASON_ARTIFACT_RUNTIME_UNAVAILABLE,
                requestMethod: $requestMethod,
                selection: null,
                committed: false,
            );

            return;
        } catch (\Throwable) {
            self::infrastructureFailure($target, $requestMethod);

            return;
        }

        try {
            $modulePlan = $container->get(ModulePlan::class);
            $config = $container->get(ConfigRepositoryInterface::class);

            if (
                !$modulePlan instanceof ModulePlan
                || !$config instanceof ConfigRepositoryInterface
            ) {
                throw new \UnexpectedValueException('http-runtime-seed-invalid');
            }
        } catch (\Throwable) {
            self::infrastructureFailure($target, $requestMethod);

            return;
        }

        if ($modulePlan->app() !== $target) {
            StartupFailureResponder::emit(
                target: $target,
                reason: StartupFailureResponder::REASON_ARTIFACT_RUNTIME_UNAVAILABLE,
                requestMethod: $requestMethod,
                selection: null,
                committed: false,
            );

            return;
        }

        // Installed classes and implicit autowiring do not activate HTTP.
        if (!$modulePlan->hasEnabledModule('platform.http')) {
            StartupFailureResponder::emit(
                target: $target,
                reason: StartupFailureResponder::REASON_MODULE_NOT_ENABLED,
                requestMethod: $requestMethod,
                selection: null,
                committed: false,
            );

            return;
        }

        try {
            require_once __DIR__ . '/SapiTransportException.php';
            require_once __DIR__ . '/SapiTransport.php';

            $guard = $container->get(HttpRuntimeEntrypointGuard::class);

            if (!$guard instanceof HttpRuntimeEntrypointGuard) {
                throw new \UnexpectedValueException('http-entrypoint-guard-invalid');
            }
        } catch (\Throwable) {
            self::infrastructureFailure($target, $requestMethod);

            return;
        }

        try {
            $guard->assertEntrypointAllowed(
                config: $config,
                modulePlan: $modulePlan,
                contributions: RuntimeDriverContributions::fromDrivers([], []),
                container: $container,
            );
            $guard->assertServerRequestFactoriesAllowed($config, $container);
        } catch (HttpFactoryReadinessException $exception) {
            StartupFailureResponder::emit(
                target: $target,
                reason: $exception->reason(),
                requestMethod: $requestMethod,
                selection: $exception->selection(),
                committed: false,
            );

            return;
        } catch (HttpRuntimeReadinessException $exception) {
            StartupFailureResponder::emit(
                target: $target,
                reason: $exception->reason(),
                requestMethod: $requestMethod,
                selection: null,
                committed: false,
            );

            return;
        } catch (RuntimeDriverConflictException|RuntimeDriverInvalidConfigException) {
            StartupFailureResponder::emit(
                target: $target,
                reason: StartupFailureResponder::REASON_RUNTIME_DRIVER_INVALID,
                requestMethod: $requestMethod,
                selection: null,
                committed: false,
            );

            return;
        } catch (\Throwable) {
            self::infrastructureFailure($target, $requestMethod);

            return;
        }

        try {
            // The Kernel matrix may admit drivers that this SAPI host cannot run.
            $classic = $config->get('kernel.runtime.http_driver') === HttpDriver::CLASSIC->value;
        } catch (\Throwable) {
            self::infrastructureFailure($target, $requestMethod);

            return;
        }

        if (!$classic) {
            StartupFailureResponder::emit(
                target: $target,
                reason: StartupFailureResponder::REASON_RUNTIME_DRIVER_INVALID,
                requestMethod: $requestMethod,
                selection: null,
                committed: false,
            );

            return;
        }

        try {
            $serverRequestFactory = $container->get(ServerRequestFactoryInterface::class);
            $uriFactory = $container->get(UriFactoryInterface::class);
            $streamFactory = $container->get(StreamFactoryInterface::class);

            if (
                !$serverRequestFactory instanceof ServerRequestFactoryInterface
                || !$uriFactory instanceof UriFactoryInterface
                || !$streamFactory instanceof StreamFactoryInterface
            ) {
                throw new \UnexpectedValueException('http-transport-factory-invalid');
            }

            $transport = new SapiTransport(
                serverRequestFactory: $serverRequestFactory,
                uriFactory: $uriFactory,
                streamFactory: $streamFactory,
            );
        } catch (\Throwable) {
            // Factory resolution cannot establish a client-input failure.
            self::infrastructureFailure($target, $requestMethod);

            return;
        }

        try {
            $request = $transport->createRequest();
        } catch (SapiTransportException $exception) {
            StartupFailureResponder::emit(
                target: $target,
                reason: match ($exception->reason()) {
                    SapiTransportException::REASON_INVALID_REQUEST => StartupFailureResponder::REASON_INVALID_REQUEST,
                    SapiTransportException::REASON_NOT_READY => StartupFailureResponder::REASON_TRANSPORT_NOT_READY,
                    default => StartupFailureResponder::REASON_INFRASTRUCTURE_FAILURE,
                },
                requestMethod: $requestMethod,
                selection: null,
                committed: $exception->committed(),
            );

            return;
        } catch (\Throwable) {
            self::infrastructureFailure($target, $requestMethod);

            return;
        }

        try {
            $requestMethod = $request->getMethod();
            $kernel = $container->get(HttpKernelInterface::class);

            if (!$kernel instanceof HttpKernelInterface) {
                throw new \UnexpectedValueException('http-kernel-invalid');
            }

            $response = $kernel->handle($request);
        } catch (\Throwable) {
            // An escaped runtime failure is not a startup readiness diagnostic.
            // Do not retry canonical error handling or runtime execution.
            self::infrastructureFailure($target, $requestMethod);

            return;
        }

        try {
            $transport->emit($response, $requestMethod);
        } catch (SapiTransportException $exception) {
            // Transport owns irreversible commitment, including buffered output.
            if (!$exception->committed()) {
                self::infrastructureFailure($target, $requestMethod);
            }
        }
    }

    private static function loadComposerAutoload(string $applicationRoot): bool
    {
        if ($applicationRoot === '') {
            return false;
        }

        $autoload = \rtrim($applicationRoot, '/\\') . '/vendor/autoload.php';
        $initialBufferLevel = \ob_get_level();
        $outputProduced = false;
        $captureClosed = false;
        $errorRaised = false;
        $valid = false;

        // Composer initialization and class autoloading must remain silent.
        // This boundary is not a sandbox for arbitrary executable PHP.
        $guard = static function () use (&$errorRaised): never {
            $errorRaised = true;

            throw new \RuntimeException('http-autoload-unavailable');
        };
        $boundary = static function () use ($guard): never {
            $guard();
        };
        $boundaryReference = \WeakReference::create($boundary);
        $initialErrorReporting = \error_reporting(0);

        \set_error_handler($boundary);
        \set_error_handler($guard);

        unset($boundary);

        try {
            $capture = static function (string $output, int $phase) use (&$outputProduced, &$captureClosed): string {
                $outputProduced = $outputProduced || $output !== '';
                $captureClosed = $captureClosed || ($phase & \PHP_OUTPUT_HANDLER_FINAL) !== 0;

                return '';
            };

            for ($index = 0; $index < 2; ++$index) {
                if (!\ob_start($capture)) {
                    return false;
                }
            }

            if (
                !\is_file($autoload)
                || !\is_readable($autoload)
                || (@require_once $autoload) === false
                || !\class_exists(ArtifactRuntimeBooter::class)
                || !\class_exists(ArtifactRuntimeInputResolver::class)
            ) {
                return false;
            }

            $valid = \ob_get_level() === $initialBufferLevel + 2 && !$captureClosed;
        } catch (\Throwable) {
            $valid = false;
        } finally {
            $cleanupGuard = static function (): bool {
                return true;
            };
            \set_error_handler($cleanupGuard);

            try {
                while (\ob_get_level() > $initialBufferLevel) {
                    $levelBeforeClose = \ob_get_level();
                    $pending = \ob_get_contents();

                    if ($pending === false) {
                        $valid = false;
                    } elseif ($pending !== '') {
                        $outputProduced = true;
                    }

                    if (!self::closeOutputBuffer(\ob_end_clean(...))) {
                        $valid = false;
                    }

                    if (\ob_get_level() >= $levelBeforeClose) {
                        $valid = false;
                        break;
                    }
                }
            } finally {
                try {
                    $handlerValid = self::restoreIncludeErrorHandlers(
                        $boundaryReference,
                        $guard,
                        $cleanupGuard,
                    );
                    $valid = $valid && $handlerValid;
                } finally {
                    \error_reporting($initialErrorReporting);
                }
            }
        }

        return $valid && !$errorRaised && !$outputProduced && \ob_get_level() === $initialBufferLevel;
    }

    /**
     * Closing a buffer can execute an installed output handler.
     *
     * @param \Closure(): bool $close
     */
    private static function closeOutputBuffer(\Closure $close): bool
    {
        try {
            return $close();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Restores the caller stack through a distinct autoload-owned boundary.
     *
     * A removed boundary must not cause caller-owned handlers to be popped.
     * This does not provide isolation from arbitrary executable PHP retaining
     * or otherwise manipulating the protective boundary itself.
     *
     * @param \WeakReference<\Closure> $boundaryReference
     */
    private static function restoreIncludeErrorHandlers(
        \WeakReference $boundaryReference,
        \Closure $guard,
        \Closure $cleanupGuard,
    ): bool {
        $expected = [$cleanupGuard, $guard];
        $unchanged = true;
        $probe = static function (): bool {
            return true;
        };

        for ($attempt = 0; $attempt < self::MAX_ERROR_HANDLER_UNWIND; ++$attempt) {
            $current = \set_error_handler($probe);
            \restore_error_handler();

            $boundary = $boundaryReference->get();

            if ($boundary === null) {
                if ($current === $cleanupGuard) {
                    \restore_error_handler();
                }

                return false;
            }

            if ($current === $boundary) {
                \restore_error_handler();

                return $unchanged && $attempt === 2;
            }

            $unchanged = $unchanged && $current === ($expected[$attempt] ?? null);

            unset($boundary);

            \restore_error_handler();
        }

        return false;
    }

    private static function infrastructureFailure(string $target, string $requestMethod): void
    {
        StartupFailureResponder::emit(
            target: $target,
            reason: StartupFailureResponder::REASON_INFRASTRUCTURE_FAILURE,
            requestMethod: $requestMethod,
            selection: null,
            committed: false,
        );
    }
}
