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

namespace Coretsia\Platform\ProblemDetails\Http\Middleware;

use Coretsia\Contracts\Observability\Errors\ErrorHandlerInterface;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Foundation\Http\Header\VaryHeaderMerger;
use Coretsia\Platform\ProblemDetails\Adapter\ErrorDescriptorToProblemDetailsAdapter;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsHtmlRenderer;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsJsonRenderer;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsRendererSelector;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/**
 * Outer PSR-15 Throwable boundary for explicitly selected HTTP targets.
 *
 * Platform/errors remains the sole normalization and reporting owner. Ordinary
 * error responses use the adapted public model for JSON, HTML, or status-only
 * presentation. Failed normalization, adaptation, Allow validation, or rendering
 * retains the fixed emergency JSON 500 response. Transport construction failures
 * preserve the downstream Throwable.
 */
final class HttpErrorHandlingMiddleware implements MiddlewareInterface
{
    private const string EMERGENCY_BODY = "{\"status\":500,\"title\":\"Internal Server Error\",\"type\":\"about:blank\"}\n";

    public function __construct(
        private readonly ErrorHandlerInterface $errorHandler,
        private readonly ErrorDescriptorToProblemDetailsAdapter $adapter,
        private readonly ProblemDetailsJsonRenderer $jsonRenderer,
        private readonly ProblemDetailsHtmlRenderer $htmlRenderer,
        private readonly ProblemDetailsRendererSelector $selector,
        private readonly ResponseFactoryInterface $responses,
        private readonly StreamFactoryInterface $streams,
        private readonly MeterPortInterface $meter,
        private readonly bool $metricsEnabled,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (Throwable $primary) {
            return $this->errorResponse($request, $primary);
        }
    }

    private function errorResponse(ServerRequestInterface $request, Throwable $primary): ResponseInterface
    {
        $status = 500;
        $body = self::EMERGENCY_BODY;
        $contentType = ProblemDetailsJsonRenderer::CONTENT_TYPE;
        $format = null;
        $allow = null;
        $ordinary = false;

        try {
            $descriptor = $this->errorHandler->handle($primary);
            $problem = $this->adapter->map($descriptor);
            $adaptedAllow = $this->adapter->allowHeader($descriptor);
            $adaptedStatus = $problem->status();
            $adaptedFormat = $this->selector->select($request, $adaptedStatus);

            $renderer = match ($adaptedFormat) {
                'json' => $this->jsonRenderer,
                'html' => $this->htmlRenderer,
                null => null,
            };
            $adaptedBody = $renderer === null ? '' : $renderer->render($problem);
            $adaptedContentType = $renderer?->contentType();

            // Commit only after every required adaptation and rendering operation succeeds.
            $status = $adaptedStatus;
            $body = $adaptedBody;
            $contentType = $adaptedContentType;
            $format = $adaptedFormat;
            $allow = $adaptedAllow;
            $ordinary = true;
        } catch (Throwable) {
            // Never retry normalization, adaptation, or rendering.
        }

        try {
            $response = $this->responses->createResponse($status);
            $stream = $this->streams->createStream($body);

            if ($contentType === null) {
                if ($response->hasHeader('Content-Type')) {
                    $response = self::requireResponse($response->withoutHeader('Content-Type'));
                }

                if ($response->hasHeader('Content-Encoding')) {
                    $response = self::requireResponse($response->withoutHeader('Content-Encoding'));
                }

                $response = self::requireResponse($response->withHeader('Content-Length', '0'));
            } else {
                $response = self::requireResponse($response->withHeader('Content-Type', $contentType));
            }

            $response = self::requireResponse($response->withHeader('Cache-Control', 'no-store'));

            if ($status === 405 && $allow !== null) {
                $response = self::requireResponse($response->withHeader('Allow', $allow));
            } elseif ($response->hasHeader('Allow')) {
                $response = self::requireResponse($response->withoutHeader('Allow'));
            }

            if ($ordinary && $format !== null && $this->selector->canVaryByAccept()) {
                $values = $response->hasHeader('Vary')
                    ? $response->getHeader('Vary')
                    : null;

                $response = self::requireResponse(
                    $response->withHeader('Vary', VaryHeaderMerger::merge($values, ['Accept'])),
                );
            }

            $response = self::requireResponse($response->withBody($stream));
        } catch (Throwable) {
            // Transport construction must not hide the original failure.
            throw $primary;
        }

        if ($this->metricsEnabled && $ordinary && $format !== null) {
            try {
                $this->meter->increment('http.error_render_total', 1, ['status' => $status, 'outcome' => $format]);
            } catch (Throwable) {
                // Meter failures cannot invalidate the constructed response.
            }
        }

        return $response;
    }

    private static function requireResponse(MessageInterface $response): ResponseInterface
    {
        if (!$response instanceof ResponseInterface) {
            throw new \RuntimeException('problem-details-response-invalid');
        }

        return $response;
    }
}
