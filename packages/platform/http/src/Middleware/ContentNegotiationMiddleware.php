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

use Coretsia\Contracts\Context\ContextKeys;
use Coretsia\Contracts\Context\ContextWriterInterface;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\SpanInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Platform\Http\Exception\NotAcceptableException;
use Coretsia\Platform\Http\Negotiation\ContentNegotiationPolicy;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * Deterministic response-format selection and context publication.
 *
 * ContentNegotiationPolicy owns source evaluation. This middleware publishes
 * only the selected canonical preference and completes decision observations
 * before downstream execution, without changing the request or response.
 *
 * @internal
 */
final readonly class ContentNegotiationMiddleware implements MiddlewareInterface
{
    public function __construct(
        private ContentNegotiationPolicy $policy,
        private ContextWriterInterface $context,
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

        $span = $this->startSpan();
        $outcome = 'failed';

        try {
            try {
                $format = $this->policy->resolve($request);
            } catch (NotAcceptableException $throwable) {
                $outcome = 'not_acceptable';

                throw $throwable;
            }

            if ($format !== 'json' && $format !== 'html') {
                throw new \LogicException('http-negotiation-format-invalid');
            }

            $this->context->set(ContextKeys::HTTP_RESPONSE_FORMAT, $format);
            $outcome = $format;
        } finally {
            $this->finishSpan($span, $outcome);

            if ($outcome === 'json' || $outcome === 'html') {
                $this->recordSelected($outcome);
            } elseif ($outcome === 'not_acceptable') {
                $this->recordNotAcceptable();
            }
        }

        return $handler->handle($request);
    }

    private function startSpan(): ?SpanInterface
    {
        if (!$this->tracingEnabled) {
            return null;
        }

        try {
            return $this->tracer->startSpan('http.negotiation', []);
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param 'json'|'html'|'not_acceptable'|'failed' $outcome */
    private function finishSpan(?SpanInterface $span, string $outcome): void
    {
        if ($span === null) {
            return;
        }

        try {
            $span->setAttribute('outcome', $outcome);
        } catch (\Throwable) {
            // Attribute updates are isolated from the negotiation decision.
        }

        try {
            $span->end();
        } catch (\Throwable) {
            // A span-ending failure cannot replace the negotiation result.
        }
    }

    /** @param 'json'|'html' $format */
    private function recordSelected(string $format): void
    {
        if (!$this->metricsEnabled) {
            return;
        }

        try {
            $this->meter->increment('http.negotiation.selected_total', 1, ['outcome' => $format]);
        } catch (\Throwable) {
            // Counter failures are isolated from successful context publication.
        }
    }

    private function recordNotAcceptable(): void
    {
        if ($this->metricsEnabled) {
            try {
                $this->meter->increment(
                    'http.negotiation.not_acceptable_total',
                    1,
                    ['status' => 406, 'outcome' => 'not_acceptable'],
                );
            } catch (\Throwable) {
                // A counter failure cannot prevent propagation of the rejection.
            }
        }

        if ($this->accessLogEnabled) {
            try {
                $this->logger->warning(
                    'http.negotiation.not_acceptable',
                    ['status' => 406, 'outcome' => 'not_acceptable'],
                );
            } catch (\Throwable) {
                // Logging is isolated independently of the rejection counter.
            }
        }
    }
}
