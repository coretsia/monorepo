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

use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\SpanInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Platform\Http\Cors\CorsPolicy;
use Coretsia\Platform\Http\Cors\CorsRequestState;
use Coretsia\Platform\Http\Exception\CorsBlockedException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * Deterministic CORS admission and preflight short-circuiting.
 *
 * CorsPolicy owns request admission. Completed decisions are handed off through
 * the invocation-local CorsRequestState; response headers and Vary remain
 * exclusively owned by HttpResponseFinalizer.
 *
 * @internal
 */
final readonly class CorsMiddleware implements MiddlewareInterface
{
    public function __construct(
        private CorsPolicy $policy,
        private ResponseFactoryInterface $responses,
        private StreamFactoryInterface $streams,
        private TracerPortInterface $tracer,
        private MeterPortInterface $meter,
        private LoggerInterface $logger,
        private bool $tracingEnabled,
        private bool $metricsEnabled,
        private bool $accessLogEnabled,
    ) {
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        if (!$this->policy->enabled()) {
            return $handler->handle($request);
        }

        $state = $request->getAttribute(CorsRequestState::ATTRIBUTE);
        if (!$state instanceof CorsRequestState) {
            throw new \LogicException('http-cors-request-state-invalid');
        }

        $operation = $this->policy->operation($request);
        if ($operation === null) {
            return $handler->handle($request->withoutAttribute(CorsRequestState::ATTRIBUTE));
        }

        $span = $this->startSpan($operation);
        $outcome = 'failed';

        try {
            $headers = $this->policy->evaluate($request, $operation);

            if ($headers === null) {
                $state->complete($operation, null);
                $outcome = 'blocked';
            } elseif ($operation === 'preflight') {
                $response = $this->createPreflightResponse();
                $state->complete($operation, $headers);
                $outcome = 'allowed';
                $this->finishSpan($span, $outcome);
                $this->recordPreflight('ok');

                return $response;
            } else {
                $state->complete($operation, $headers);
                $request = $request->withoutAttribute(CorsRequestState::ATTRIBUTE);
                $outcome = 'allowed';
            }
        } catch (\Throwable $throwable) {
            $this->finishSpan($span, 'failed');

            throw $throwable;
        }

        $this->finishSpan($span, $outcome);

        if ($outcome === 'blocked') {
            $this->recordBlocked($operation);

            throw CorsBlockedException::blocked();
        }

        return $handler->handle($request);
    }

    private function createPreflightResponse(): ResponseInterface
    {
        try {
            $response = $this->responses->createResponse(204);
            if ($response->getStatusCode() !== 204) {
                throw new \RuntimeException('http-cors-preflight-response-invalid');
            }

            $body = $this->streams->createStream('');
            $finalized = $response->withBody($body);
            if (
                !$finalized instanceof ResponseInterface
                || $finalized->getStatusCode() !== 204
                || $finalized->getBody() !== $body
            ) {
                throw new \RuntimeException('http-cors-preflight-response-invalid');
            }

            return $finalized;
        } catch (\Throwable) {
            throw new \RuntimeException('http-cors-preflight-response-invalid');
        }
    }

    private function startSpan(string $operation): ?SpanInterface
    {
        if (!$this->tracingEnabled) {
            return null;
        }

        try {
            return $this->tracer->startSpan('http.cors', ['operation' => $operation]);
        } catch (\Throwable) {
            return null;
        }
    }

    private function finishSpan(?SpanInterface $span, string $outcome): void
    {
        if ($span === null) {
            return;
        }

        try {
            $span->setAttribute('outcome', $outcome);
        } catch (\Throwable) {
            // Attribute updates are isolated from the admission result.
        }

        try {
            $span->end();
        } catch (\Throwable) {
            // A span-ending failure cannot replace the admission result.
        }
    }

    private function recordPreflight(string $outcome): void
    {
        if (!$this->metricsEnabled) {
            return;
        }

        try {
            $this->meter->increment('http.cors.preflight_total', 1, ['outcome' => $outcome]);
        } catch (\Throwable) {
            // Counter failures are isolated from the completed CORS decision.
        }
    }

    private function recordBlocked(string $operation): void
    {
        if ($this->metricsEnabled) {
            if ($operation === 'preflight') {
                try {
                    $this->meter->increment('http.cors.preflight_total', 1, ['outcome' => 'blocked']);
                } catch (\Throwable) {
                    // The blocked counter is attempted independently.
                }
            }

            try {
                $this->meter->increment(
                    'http.cors.blocked_total',
                    1,
                    ['status' => 403, 'outcome' => 'blocked'],
                );
            } catch (\Throwable) {
                // A counter failure cannot prevent the blocked exception.
            }
        }

        if ($this->accessLogEnabled) {
            try {
                $this->logger->warning(
                    'http.cors.blocked',
                    [
                        'operation' => $operation,
                        'outcome' => 'blocked',
                        'status' => 403,
                    ],
                );
            } catch (\Throwable) {
                // Logging cannot prevent propagation of the blocked decision.
            }
        }
    }
}
