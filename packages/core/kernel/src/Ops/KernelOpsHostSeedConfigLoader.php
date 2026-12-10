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

namespace Coretsia\Kernel\Ops;

use Coretsia\Foundation\Module\FoundationModule;
use Coretsia\Kernel\Config\Source\ComposerPackageInstallPathResolver;
use Coretsia\Kernel\Module\KernelModule;

/**
 * Loads the exact Foundation and Kernel package seed configuration required by
 * the Kernel source operations host and configured artifact runtime input resolution.
 *
 * This helper deliberately does not load application, environment, preset, or
 * generated configuration and does not execute ConfigKernel Phase B.
 *
 * @internal Kernel package seed configuration loading helper.
 */
final readonly class KernelOpsHostSeedConfigLoader
{
    private const string FOUNDATION_CONFIG = 'config/foundation.php';
    private const string KERNEL_CONFIG = 'config/kernel.php';
    private const int MAX_ERROR_HANDLER_UNWIND = 256;

    public function __construct(
        private ComposerPackageInstallPathResolver $installPathResolver,
    ) {
    }

    /**
     * @return array{
     *     foundation: array<string,mixed>,
     *     kernel: array<string,mixed>
     * }
     */
    public function load(): array
    {
        try {
            $foundationRoot = self::evaluateSilently(
                fn (): string => $this->installPathResolver->resolve(
                    FoundationModule::COMPOSER_PACKAGE,
                ),
            );
            $kernelRoot = self::evaluateSilently(
                fn (): string => $this->installPathResolver->resolve(
                    KernelModule::COMPOSER_PACKAGE,
                ),
            );

            return [
                FoundationModule::CONFIG_ROOT => $this->loadRequiredMap(
                    packageRoot: $foundationRoot,
                    relativePath: self::FOUNDATION_CONFIG,
                ),
                KernelModule::CONFIG_ROOT => $this->loadRequiredMap(
                    packageRoot: $kernelRoot,
                    relativePath: self::KERNEL_CONFIG,
                ),
            ];
        } catch (\Throwable) {
            throw self::loadFailed();
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function loadRequiredMap(
        string $packageRoot,
        string $relativePath,
    ): array {
        if (
            $relativePath !== self::FOUNDATION_CONFIG
            && $relativePath !== self::KERNEL_CONFIG
        ) {
            throw self::loadFailed();
        }

        $configPath = $packageRoot
            . \DIRECTORY_SEPARATOR
            . \str_replace('/', \DIRECTORY_SEPARATOR, $relativePath);

        $config = self::evaluateSilently(static function () use ($configPath): mixed {
            if (!\is_file($configPath) || !\is_readable($configPath)) {
                throw self::loadFailed();
            }

            return require $configPath;
        });

        if (!\is_array($config) || !self::isStringMap($config)) {
            throw self::loadFailed();
        }

        return $config;
    }

    /**
     * Executes one loading operation without forwarding diagnostic output.
     *
     * The protective buffer contains premature capture closure. This is not
     * a sandbox for arbitrary executable PHP.
     *
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    private static function evaluateSilently(callable $operation): mixed
    {
        $initialBufferLevel = \ob_get_level();
        $outputProduced = false;
        $captureClosed = false;
        $errorRaised = false;
        $valid = true;
        $result = null;

        $guard = static function (
            int $severity,
            string $_message,
            string $_file,
            int $_line,
        ) use (&$errorRaised): never {
            $errorRaised = true;

            throw new \ErrorException(
                'kernel-ops-host-seed-config-read-failed',
                0,
                $severity,
            );
        };
        // Keep a distinct boundary below the evaluation handler so that a
        // disabled handler or a repeated caller callable cannot hide it.
        $boundary = static function (
            int $severity,
            string $message,
            string $file,
            int $line,
        ) use ($guard): never {
            $guard($severity, $message, $file, $line);
        };

        $initialErrorReporting = \error_reporting(0);
        $boundaryReference = \WeakReference::create($boundary);

        \set_error_handler($boundary);
        \set_error_handler($guard);

        unset($boundary);

        try {
            $capture = static function (string $chunk, int $phase) use (&$outputProduced, &$captureClosed): string {
                if ($chunk !== '') {
                    $outputProduced = true;
                }

                if (($phase & \PHP_OUTPUT_HANDLER_FINAL) !== 0) {
                    $captureClosed = true;
                }

                return '';
            };

            for ($index = 0; $index < 2; ++$index) {
                if (!\ob_start($capture)) {
                    throw self::loadFailed();
                }
            }

            $result = $operation();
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

        if (
            !$valid || $errorRaised || $outputProduced
            || \ob_get_level() !== $initialBufferLevel
        ) {
            throw self::loadFailed();
        }

        /** @var T $result */
        return $result;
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
     * Restores the caller stack through a distinct loader-owned boundary.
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

    /**
     * @param array<array-key,mixed> $value
     */
    private static function isStringMap(array $value): bool
    {
        if ($value !== [] && \array_is_list($value)) {
            return false;
        }

        foreach ($value as $key => $_item) {
            if (!\is_string($key)) {
                return false;
            }
        }

        return true;
    }

    private static function loadFailed(): \RuntimeException
    {
        return new \RuntimeException('kernel-ops-host-seed-config-load-failed');
    }
}
