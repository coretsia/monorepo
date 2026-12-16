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

namespace Coretsia\Platform\Http\Body;

use Coretsia\Platform\Http\Exception\BodyTooLargeException;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;

/**
 * Shared bounded PSR-7 request-body reading and preservation.
 *
 * Seekable streams are read from offset zero with their original cursor
 * restored. Non-seekable streams must expose their current cursor through
 * `tell()`, report offset zero, and represent the complete unread body.
 * A non-zero cursor is rejected before reading; an unavailable cursor is an
 * infrastructure failure. Request preservation reconstructs non-seekable
 * bodies through PSR-17 only.
 *
 * @internal
 */
final class BoundedRequestBodyReader
{
    private function __construct()
    {
    }

    public static function read(StreamInterface $body, int $maxBodyBytes): string
    {
        self::assertBudget($maxBodyBytes);

        return self::readBody($body, $maxBodyBytes, self::isSeekable($body));
    }

    /**
     * @return array{request: ServerRequestInterface, body: string}
     */
    public static function readPreserving(
        ServerRequestInterface $request,
        StreamFactoryInterface $streams,
        int $maxBodyBytes,
    ): array {
        self::assertBudget($maxBodyBytes);

        try {
            $body = $request->getBody();
        } catch (\Throwable) {
            throw new \RuntimeException('http-request-body-stream-invalid');
        }

        $seekable = self::isSeekable($body);
        $buffer = self::readBody($body, $maxBodyBytes, $seekable);

        if (!$seekable) {
            try {
                $preserved = $request->withBody($streams->createStream($buffer));
                if (!$preserved instanceof ServerRequestInterface) {
                    throw new \RuntimeException('http-request-body-stream-invalid');
                }

                $request = $preserved;
            } catch (\Throwable) {
                throw new \RuntimeException('http-request-body-stream-invalid');
            }
        }

        return ['request' => $request, 'body' => $buffer];
    }

    private static function assertBudget(int $maxBodyBytes): void
    {
        if ($maxBodyBytes < 1 || $maxBodyBytes > 16_777_216) {
            throw new \InvalidArgumentException('http-request-body-limit-invalid');
        }
    }

    private static function isSeekable(StreamInterface $body): bool
    {
        try {
            return $body->isSeekable();
        } catch (\Throwable) {
            throw new \RuntimeException('http-request-body-stream-invalid');
        }
    }

    private static function readBody(StreamInterface $body, int $maxBodyBytes, bool $seekable): string
    {
        if (!$seekable) {
            try {
                $position = $body->tell();
            } catch (\Throwable) {
                throw new \RuntimeException('http-request-body-stream-invalid');
            }

            if ($position !== 0) {
                throw BodyTooLargeException::tooLarge();
            }

            return self::readBounded($body, $maxBodyBytes);
        }

        try {
            $position = $body->tell();
        } catch (\Throwable) {
            throw new \RuntimeException('http-request-body-stream-invalid');
        }

        $primary = null;
        try {
            try {
                $body->rewind();
            } catch (\Throwable) {
                throw new \RuntimeException('http-request-body-stream-invalid');
            }

            return self::readBounded($body, $maxBodyBytes);
        } catch (\Throwable $throwable) {
            $primary = $throwable;
            throw $throwable;
        } finally {
            try {
                $body->seek($position);
            } catch (\Throwable) {
                if ($primary === null) {
                    throw new \RuntimeException('http-request-body-stream-invalid');
                }
            }
        }
    }

    private static function readBounded(StreamInterface $body, int $maxBodyBytes): string
    {
        try {
            if (!$body->isReadable()) {
                throw new \RuntimeException('http-request-body-stream-invalid');
            }
        } catch (\Throwable) {
            throw new \RuntimeException('http-request-body-stream-invalid');
        }

        $buffer = '';
        $emptyRead = false;
        while (true) {
            try {
                if ($body->eof()) {
                    return $buffer;
                }

                $length = \min(8192, $maxBodyBytes + 1 - \strlen($buffer));
                $chunk = $body->read($length);
            } catch (\Throwable) {
                throw new \RuntimeException('http-request-body-stream-invalid');
            }

            if (\strlen($chunk) > $length) {
                throw new \RuntimeException('http-request-body-stream-invalid');
            }

            if ($chunk === '') {
                if ($emptyRead) {
                    throw new \RuntimeException('http-request-body-stream-invalid');
                }

                $emptyRead = true;

                continue;
            }

            $emptyRead = false;
            $buffer .= $chunk;

            if (\strlen($buffer) > $maxBodyBytes) {
                throw BodyTooLargeException::tooLarge();
            }
        }
    }
}
