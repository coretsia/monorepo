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

namespace Coretsia\Platform\Http\Middleware;

use Coretsia\Platform\Http\Body\BoundedRequestBodyReader;
use Coretsia\Platform\Http\Exception\BodyTooLargeException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Strict bounded request-body verification before JSON and URL-encoded form
 * parsing.
 *
 * The shared reader verifies complete seekable streams from offset zero and
 * restores their original position. Complete unread non-seekable streams are
 * reconstructed through the configured PSR-17 factory, preserving raw body
 * bytes for subsequent parsers.
 *
 * @internal
 */
final readonly class RequestBodySizeLimitMiddleware implements MiddlewareInterface
{
    private const int MAX_CONTENT_LENGTH_BYTES = 64;

    public function __construct(
        private StreamFactoryInterface $streams,
        private int $maxBodyBytes,
    ) {
        if ($this->maxBodyBytes < 1 || $this->maxBodyBytes > 16_777_216) {
            throw new \InvalidArgumentException('http-request-body-limit-invalid');
        }
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        $contentLength = $request->getHeader('Content-Length');
        if (
            $request->hasHeader('Content-Length')
            && ($contentLength === [] || $request->hasHeader('Transfer-Encoding'))
        ) {
            throw BodyTooLargeException::tooLarge();
        }

        self::assertContentLength($contentLength, $this->maxBodyBytes);
        ['request' => $request] = BoundedRequestBodyReader::readPreserving(
            $request,
            $this->streams,
            $this->maxBodyBytes,
        );

        return $handler->handle($request);
    }

    /**
     * @param list<string> $values
     */
    private static function assertContentLength(array $values, int $limit): void
    {
        if ($values === []) {
            return;
        }

        if (
            \count($values) !== 1
            || $values[0] === ''
            || \strlen($values[0]) > self::MAX_CONTENT_LENGTH_BYTES
            || \preg_match('/\A[0-9]+\z/D', $values[0]) !== 1
        ) {
            throw BodyTooLargeException::tooLarge();
        }

        $length = \ltrim($values[0], '0');
        if ($length === '') {
            return;
        }

        $limitText = (string) $limit;
        if (
            \strlen($length) > \strlen($limitText)
            || (\strlen($length) === \strlen($limitText) && \strcmp($length, $limitText) > 0)
        ) {
            throw BodyTooLargeException::tooLarge();
        }
    }
}
