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

namespace Coretsia\Kernel\Container\Provider;

use Coretsia\Contracts\Module\ModuleDescriptor;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Module\ModuleResolution;

/**
 * Resolves the ordered container definition provider plan from one module
 * resolution snapshot and the authoritative application root.
 *
 * The resolver never instantiates providers. Native module providers retain
 * topological module order and module-declared provider order. Console
 * composition admits eligible contribution providers from the same manifest
 * using actual owner-enabled target membership. Application-owned providers
 * for the selected target follow in their exact declaration order.
 *
 * Application provider declarations are trusted application-owned PHP source.
 * They participate in container composition only and do not select runtime
 * modules or declare installation requirements.
 *
 * @internal Kernel compile-time provider planning service.
 */
final readonly class ContainerProviderPlanResolver
{
    private const int MAX_PROVIDER_CLASS_BYTES = 512;
    private const int MAX_ERROR_HANDLER_UNWIND = 256;

    public function resolve(
        ModuleResolution $resolution,
        string $applicationRoot,
    ): ContainerProviderPlan {
        $entries = [];
        $seenProviders = [];
        $manifest = $resolution->manifest();
        $plan = $resolution->plan();
        $target = $plan->app();
        $isConsole = $target === AppTarget::Console->value;
        $enabledTargetsByModule = [];

        if ($isConsole) {
            $projectPlans = $resolution->projectModulePlans();

            if ($resolution->projectTargets() === [] || $projectPlans === []) {
                throw self::providerInvalid();
            }

            foreach ($projectPlans as $projectTarget => $projectPlan) {
                foreach ($projectPlan->enabled() as $moduleId) {
                    $enabledTargetsByModule[$moduleId->value()][] = $projectTarget;
                }
            }
        }

        foreach ($plan->topologicalOrder() as $moduleOrder => $moduleId) {
            $descriptor = $manifest->get($moduleId->value());

            if (!$descriptor instanceof ModuleDescriptor) {
                throw self::providerInvalid();
            }

            $enabledTargets = $isConsole
                ? ($enabledTargetsByModule[$moduleId->value()] ?? throw self::providerInvalid())
                : [$target];

            foreach (
                self::providerClasses($descriptor) as $providerOrder => $providerClass
            ) {
                self::admitProviderClass($providerClass, $seenProviders);

                $entries[] = [
                    'moduleId' => $moduleId->value(),
                    'providerClass' => $providerClass,
                    'moduleOrder' => $moduleOrder,
                    'providerOrder' => $providerOrder,
                    'kind' => 'native',
                    'enabledTargets' => $enabledTargets,
                ];
            }
        }

        $nextModuleOrder = \count($plan->topologicalOrder());

        if ($isConsole) {
            foreach ($manifest->modules() as $descriptor) {
                $ownerModuleId = $descriptor->moduleId();
                $enabledTargets = $enabledTargetsByModule[$ownerModuleId] ?? [];
                $providerOrder = 0;

                foreach (self::consoleProviderDeclarations($descriptor) as $declaration) {
                    $installedProject = $declaration['availability'] === 'installed-project';

                    if (
                        !$installedProject
                        && ($enabledTargets === [] || $plan->hasExcludedModule($ownerModuleId))
                    ) {
                        continue;
                    }

                    $providerClass = $declaration['providerClass'];
                    self::admitProviderClass($providerClass, $seenProviders);

                    $entries[] = [
                        'moduleId' => $ownerModuleId,
                        'providerClass' => $providerClass,
                        'moduleOrder' => $nextModuleOrder,
                        'providerOrder' => $providerOrder,
                        'kind' => $installedProject ? 'project-contribution' : 'contribution',
                        'enabledTargets' => $enabledTargets,
                    ];

                    ++$providerOrder;
                }

                if ($providerOrder !== 0) {
                    ++$nextModuleOrder;
                }
            }
        }

        foreach (
            self::applicationProviderClasses(
                $applicationRoot,
                $resolution->plan()->app(),
            ) as $providerOrder => $providerClass
        ) {
            self::admitProviderClass($providerClass, $seenProviders);

            $entries[] = [
                'moduleId' => null,
                'providerClass' => $providerClass,
                'moduleOrder' => $nextModuleOrder,
                'providerOrder' => $providerOrder,
                'kind' => 'application',
                'enabledTargets' => [$target],
            ];
        }

        try {
            return new ContainerProviderPlan($entries);
        } catch (\InvalidArgumentException $exception) {
            throw self::providerInvalid($exception);
        }
    }

    /**
     * @return list<non-empty-string>
     */
    private static function applicationProviderClasses(
        string $applicationRoot,
        string $target,
    ): array {
        try {
            return self::withoutProviderErrorHandler(
                static function () use ($applicationRoot, $target): array {
                    \clearstatcache(true);
                    if (
                        $applicationRoot === ''
                        || \trim($applicationRoot) !== $applicationRoot
                        || \str_contains($applicationRoot, "\r")
                        || \str_contains($applicationRoot, "\n")
                        || \preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $applicationRoot) === 1
                        || !AppTarget::isKnown($target)
                    ) {
                        throw self::providerInvalid();
                    }

                    $root = \realpath($applicationRoot);

                    if (!\is_string($root) || !\is_dir($root)) {
                        throw self::providerInvalid();
                    }

                    $apps = self::optionalDeclarationChild($root, 'apps');

                    if ($apps === null) {
                        return [];
                    }

                    if (!\is_dir($apps)) {
                        throw self::providerInvalid();
                    }

                    $path = self::optionalDeclarationChild($apps, 'providers.php');

                    if ($path === null) {
                        return [];
                    }

                    if (!\is_file($path) || !\is_readable($path)) {
                        throw self::providerInvalid();
                    }

                    $declaration = self::withoutProviderOutput(
                        static fn (): mixed => require $path,
                    );

                    if (!\is_array($declaration)) {
                        throw self::providerInvalid();
                    }

                    $selected = [];

                    foreach ($declaration as $app => $providers) {
                        if (
                            !\is_string($app)
                            || !AppTarget::isKnown($app)
                            || !\is_array($providers)
                            || !\array_is_list($providers)
                        ) {
                            throw self::providerInvalid();
                        }

                        foreach ($providers as $providerClass) {
                            if (
                                !\is_string($providerClass)
                                || !self::isProviderClassName($providerClass)
                            ) {
                                throw self::providerInvalid();
                            }

                            if ($app === $target) {
                                $selected[] = $providerClass;
                            }
                        }
                    }

                    return $selected;
                },
            );
        } catch (\Throwable) {
            throw self::providerInvalid();
        }
    }

    private static function optionalDeclarationChild(
        string $directory,
        string $name,
    ): ?string {
        if (
            !\is_dir($directory)
            || (\DIRECTORY_SEPARATOR !== '\\' && !\is_executable($directory))
        ) {
            throw self::providerInvalid();
        }

        $entries = \scandir($directory);

        if (!\is_array($entries)) {
            throw self::providerInvalid();
        }

        $path = \rtrim($directory, \DIRECTORY_SEPARATOR) . \DIRECTORY_SEPARATOR . $name;

        if (!\in_array($name, $entries, true)) {
            if (\file_exists($path) || \is_link($path)) {
                throw self::providerInvalid();
            }

            return null;
        }

        if (\is_link($path) || \realpath($path) !== $path) {
            throw self::providerInvalid();
        }

        return $path;
    }

    /**
     * Executes provider admission with a bounded error-handler stack boundary.
     *
     * @template T
     * @param \Closure(): T $operation
     * @return T
     */
    private static function withoutProviderErrorHandler(\Closure $operation): mixed
    {
        $errorRaised = false;
        $guard = static function (
            int $_severity,
            string $_message,
            string $_file,
            int $_line,
        ) use (&$errorRaised): never {
            $errorRaised = true;

            throw self::providerInvalid();
        };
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
            return $operation();
        } finally {
            $cleanupGuard = static function (): bool {
                return true;
            };
            \set_error_handler($cleanupGuard);

            try {
                $handlerValid = self::restoreProviderErrorHandlers(
                    $boundaryReference,
                    $guard,
                    $cleanupGuard,
                );
            } catch (\Throwable) {
                $handlerValid = false;
            } finally {
                \error_reporting($initialErrorReporting);
            }

            if (!$handlerValid || $errorRaised) {
                throw self::providerInvalid();
            }
        }
    }

    /**
     * Executes a provider operation without forwarding observable output.
     *
     * The second capture buffer contains one premature closure of the inner
     * capture. This is not a sandbox for arbitrary executable PHP.
     *
     * @template T
     * @param \Closure(): T $operation
     * @return T
     */
    private static function withoutProviderOutput(\Closure $operation): mixed
    {
        $level = \ob_get_level();
        $hasOutput = false;
        $captureClosed = false;
        $valid = true;
        $result = null;

        $capture = static function (
            string $output,
            int $phase,
        ) use (&$hasOutput, &$captureClosed): string {
            $hasOutput = $hasOutput || $output !== '';

            if (($phase & \PHP_OUTPUT_HANDLER_FINAL) !== 0) {
                $captureClosed = true;
            }

            return '';
        };

        try {
            for ($index = 0; $index < 2; ++$index) {
                if (!\ob_start($capture)) {
                    throw self::providerInvalid();
                }
            }

            $result = $operation();
            $valid = \ob_get_level() === $level + 2 && !$captureClosed;
        } catch (\Throwable) {
            $valid = false;
        } finally {
            while (\ob_get_level() > $level) {
                $levelBeforeClose = \ob_get_level();
                $pending = \ob_get_contents();

                if ($pending === false) {
                    $valid = false;
                } elseif ($pending !== '') {
                    $hasOutput = true;
                }

                if (!self::closeOutputBuffer(\ob_end_clean(...))) {
                    $valid = false;
                }

                if (\ob_get_level() >= $levelBeforeClose) {
                    $valid = false;
                    break;
                }
            }
        }

        if (!$valid || $hasOutput || \ob_get_level() !== $level) {
            throw self::providerInvalid();
        }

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
     * Restores the caller stack through a distinct provider-owned boundary.
     *
     * A removed boundary must not cause caller-owned handlers to be popped.
     * This does not provide isolation from arbitrary executable PHP retaining
     * or otherwise manipulating the protective boundary itself.
     *
     * @param \WeakReference<\Closure> $boundaryReference
     */
    private static function restoreProviderErrorHandlers(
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
     * @return list<non-empty-string>
     */
    private static function providerClasses(
        ModuleDescriptor $descriptor,
    ): array {
        $providers = $descriptor->metadata()['providers'] ?? [];

        if (!\is_array($providers) || !\array_is_list($providers)) {
            throw self::providerInvalid();
        }

        $normalized = [];

        foreach ($providers as $providerClass) {
            if (
                !\is_string($providerClass)
                || !self::isProviderClassName($providerClass)
            ) {
                throw self::providerInvalid();
            }

            $normalized[] = $providerClass;
        }

        /** @var list<non-empty-string> $normalized */
        return $normalized;
    }

    /**
     * @return list<array{
     *     providerClass: non-empty-string,
     *     availability: 'enabled'|'installed-project'
     * }>
     */
    private static function consoleProviderDeclarations(ModuleDescriptor $descriptor): array
    {
        $metadata = $descriptor->metadata();
        $declarations = \array_key_exists('consoleProviders', $metadata)
            ? $metadata['consoleProviders']
            : [];

        if (!\is_array($declarations) || !\array_is_list($declarations)) {
            throw self::providerInvalid();
        }

        $normalized = [];

        foreach ($declarations as $declaration) {
            if (
                !\is_array($declaration)
                || \count($declaration) !== 2
                || !\is_string($declaration['providerClass'] ?? null)
                || !self::isProviderClassName($declaration['providerClass'])
                || !\in_array($declaration['availability'] ?? null, ['enabled', 'installed-project'], true)
            ) {
                throw self::providerInvalid();
            }

            $normalized[] = [
                'providerClass' => $declaration['providerClass'],
                'availability' => $declaration['availability'],
            ];
        }

        /** @var list<array{providerClass: non-empty-string, availability: 'enabled'|'installed-project'}> $normalized */
        return $normalized;
    }

    /**
     * @param array<string, true> $seenProviders
     */
    private static function admitProviderClass(
        string $providerClass,
        array &$seenProviders,
    ): void {
        self::assertDefinitionProviderClass($providerClass);

        $providerKey = \strtolower($providerClass);

        if (isset($seenProviders[$providerKey])) {
            throw self::providerInvalid();
        }

        $seenProviders[$providerKey] = true;
    }

    private static function assertDefinitionProviderClass(
        string $providerClass,
    ): void {
        try {
            self::withoutProviderErrorHandler(
                static function () use ($providerClass): void {
                    $exists = self::withoutProviderOutput(
                        static fn (): bool => \class_exists($providerClass),
                    );

                    if (!$exists) {
                        throw self::providerInvalid();
                    }

                    $reflection = new \ReflectionClass($providerClass);
                    $constructor = $reflection->getConstructor();

                    if (
                        $reflection->getName() !== $providerClass
                        || !$reflection->isInstantiable()
                        || ($constructor !== null && $constructor->getNumberOfRequiredParameters() !== 0)
                        || !$reflection->implementsInterface(ContainerDefinitionProviderInterface::class)
                    ) {
                        throw self::providerInvalid();
                    }
                },
            );
        } catch (\Throwable $exception) {
            throw self::providerInvalid($exception);
        }
    }

    private static function isProviderClassName(
        string $providerClass,
    ): bool {
        if (
            $providerClass === ''
            || \strlen($providerClass) > self::MAX_PROVIDER_CLASS_BYTES
        ) {
            return false;
        }

        return \preg_match(
            '/\A(?:[A-Za-z_][A-Za-z0-9_]*\\\\)+' . '[A-Za-z_][A-Za-z0-9_]*\z/D',
            $providerClass,
        ) === 1;
    }

    private static function providerInvalid(
        ?\Throwable $previous = null,
    ): ContainerDefinitionInvalidException {
        return ContainerDefinitionInvalidException::withReason(
            reason: ContainerDefinitionInvalidException::REASON_PROVIDER_INVALID,
            previous: $previous,
        );
    }
}
