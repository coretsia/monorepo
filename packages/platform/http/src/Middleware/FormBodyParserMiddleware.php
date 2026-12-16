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
use Coretsia\Platform\Http\Body\UrlEncodedFormDecoder;
use Coretsia\Platform\Http\Exception\BadFormException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Bounded URL-encoded form parsing that preserves the raw PSR-7 request body.
 *
 * Content-Type admission is limited to application/x-www-form-urlencoded.
 * URL-encoded field decoding remains exclusively owned by UrlEncodedFormDecoder.
 *
 * @internal
 */
final readonly class FormBodyParserMiddleware implements MiddlewareInterface
{
    private const int MAX_CONTENT_TYPE_BYTES = 512;

    private const string TOKEN_CHARS = "!#$%&'*+.^_`|~"
        . '0123456789'
        . 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'
        . 'abcdefghijklmnopqrstuvwxyz'
        . '-';

    public function __construct(
        private StreamFactoryInterface $streams,
        private bool $enabled,
        private int $maxFields,
        private int $maxDepth,
        private int $maxBodyBytes,
    ) {
        if (
            $this->maxFields < 1
            || $this->maxFields > 4096
            || $this->maxDepth < 1
            || $this->maxDepth > 32
            || $this->maxBodyBytes < 1
            || $this->maxBodyBytes > 16_777_216
        ) {
            throw new \InvalidArgumentException('http-request-form-config-invalid');
        }
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        if (!$this->enabled) {
            return $handler->handle($request);
        }

        if (!self::isFormContentType($request)) {
            return $handler->handle($request);
        }

        $preserved = BoundedRequestBodyReader::readPreserving(
            $request,
            $this->streams,
            $this->maxBodyBytes,
        );

        $request = $preserved['request'];
        $parsed = UrlEncodedFormDecoder::decode(
            $preserved['body'],
            $this->maxFields,
            $this->maxDepth,
        );

        return $handler->handle($request->withParsedBody($parsed));
    }

    private static function isFormContentType(ServerRequestInterface $request): bool
    {
        $values = $request->getHeader('Content-Type');

        if ($values === []) {
            if ($request->hasHeader('Content-Type')) {
                throw BadFormException::invalid();
            }

            return false;
        }

        if (
            \count($values) !== 1
            || !\is_string($values[0])
            || \strlen($values[0]) > self::MAX_CONTENT_TYPE_BYTES
        ) {
            throw BadFormException::invalid();
        }

        $parts = \explode(';', $values[0]);
        $mediaType = \strtolower(\trim(\array_shift($parts), " \t"));

        if (
            \preg_match(
                '/\A[!#$%&\'*+.^_`|~0-9A-Za-z-]+\/[!#$%&\'*+.^_`|~0-9A-Za-z-]+\z/D',
                $mediaType,
            ) !== 1
        ) {
            throw BadFormException::invalid();
        }

        if ($mediaType !== 'application/x-www-form-urlencoded') {
            return false;
        }

        self::validateFormParameters($parts);

        return true;
    }

    /**
     * @param list<string> $parameters
     */
    private static function validateFormParameters(array $parameters): void
    {
        if ($parameters === []) {
            return;
        }

        if (\count($parameters) !== 1) {
            throw BadFormException::invalid();
        }

        $parameter = \trim($parameters[0], " \t");
        $pattern = '/\\A([' . self::TOKEN_CHARS . ']+)'
            . '[ \\t]*=[ \\t]*(?:"([' . self::TOKEN_CHARS . ']+)"'
            . '|([' . self::TOKEN_CHARS . ']+))\\z/D';

        if (
            \preg_match($pattern, $parameter, $matches) !== 1
            || \strcasecmp($matches[1], 'charset') !== 0
        ) {
            throw BadFormException::invalid();
        }

        $charset = $matches[2] !== '' ? $matches[2] : $matches[3];
        if (\strcasecmp($charset, 'utf-8') !== 0) {
            throw BadFormException::invalid();
        }
    }
}
