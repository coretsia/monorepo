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

namespace Coretsia\Platform\HttpApp\Action;

use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Platform\HttpApp\Exception\HttpAppDispatchException;

/**
 * Admits explicitly tagged application actions through Foundation.
 *
 * The canonical http_app.action tag supplies logical service identities.
 * Handler construction and lifecycle remain container-owned; no tag snapshot,
 * resolved action, or reflection state is retained by this resolver.
 *
 * @internal
 */
final readonly class HandlerResolver
{
    public function __construct(
        private Container $container,
        private TagRegistry $tags,
    ) {
    }

    public function resolve(string $actionId): object
    {
        $admitted = false;

        foreach ($this->tags->all(ReservedTags::HTTP_APP_ACTION) as $taggedService) {
            $serviceId = $taggedService->id();

            if (
                \strlen($serviceId) > 256
                || \preg_match('/\A[A-Za-z_][A-Za-z0-9_.:-]*\z/D', $serviceId) !== 1
                || $taggedService->priority() !== 0
                || $taggedService->meta() !== []
            ) {
                throw HttpAppDispatchException::withReason(
                    HttpAppDispatchException::REASON_HANDLER_INVALID,
                );
            }

            try {
                ContainerValueReference::service($serviceId);
            } catch (\InvalidArgumentException) {
                throw HttpAppDispatchException::withReason(
                    HttpAppDispatchException::REASON_HANDLER_INVALID,
                );
            }

            if ($serviceId === $actionId) {
                $admitted = true;
            }
        }

        if (!$admitted) {
            throw HttpAppDispatchException::withReason(
                HttpAppDispatchException::REASON_HANDLER_UNMAPPED,
            );
        }

        try {
            if (!\in_array($actionId, $this->container->serviceIds(), true)) {
                throw HttpAppDispatchException::withReason(
                    HttpAppDispatchException::REASON_HANDLER_UNAVAILABLE,
                );
            }

            $action = $this->container->get($actionId);
        } catch (\Throwable) {
            throw HttpAppDispatchException::withReason(
                HttpAppDispatchException::REASON_HANDLER_UNAVAILABLE,
            );
        }

        if (!\is_object($action)) {
            throw HttpAppDispatchException::withReason(
                HttpAppDispatchException::REASON_HANDLER_INVALID,
            );
        }

        self::reflectAction($action);

        return $action;
    }

    /**
     * Admits the actual invocation method without executing the action.
     *
     * Shared by the package-internal argument and invocation boundaries; the
     * returned reflection is invocation-local and MUST NOT be cached.
     *
     * @internal
     */
    public static function reflectAction(object $action): \ReflectionMethod
    {
        if ($action instanceof \Closure) {
            throw HttpAppDispatchException::withReason(
                HttpAppDispatchException::REASON_HANDLER_INVALID,
            );
        }

        try {
            $method = new \ReflectionMethod($action, '__invoke');
            if (!$method->isPublic() || $method->isStatic()) {
                throw HttpAppDispatchException::withReason(
                    HttpAppDispatchException::REASON_HANDLER_INVALID,
                );
            }

            foreach ($method->getParameters() as $parameter) {
                $type = $parameter->getType();
                if (
                    $parameter->isPassedByReference()
                    || $parameter->isVariadic()
                    || ($type !== null && !$type instanceof \ReflectionNamedType)
                ) {
                    throw HttpAppDispatchException::withReason(
                        HttpAppDispatchException::REASON_HANDLER_INVALID,
                    );
                }
            }
        } catch (\Throwable) {
            throw HttpAppDispatchException::withReason(
                HttpAppDispatchException::REASON_HANDLER_INVALID,
            );
        }

        return $method;
    }
}
