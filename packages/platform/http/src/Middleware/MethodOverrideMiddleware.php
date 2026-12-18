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
use Coretsia\Platform\Http\Exception\InvalidMethodOverrideException;
use Coretsia\Platform\Http\HttpsRedirect\HttpsRedirectPolicy;
use Coretsia\Platform\Http\MethodOverride\MethodOverridePolicy;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * Deterministic method override with preservation of earlier HTTP admission.
 *
 * MethodOverridePolicy owns source evaluation. Shared CORS and HTTPS redirect
 * policies restrict the target method without repeating request admission.
 * The accepted decision changes only the PSR-7 request method. Decision
 * observations complete independently of downstream HTTP execution.
 *
 * @internal
 */
final readonly class MethodOverrideMiddleware implements MiddlewareInterface
{
    public function __construct(
        private MethodOverridePolicy $policy,
        private CorsPolicy $corsPolicy,
        private HttpsRedirectPolicy $httpsRedirectPolicy,
        private TracerPortInterface $tracer,
        private MeterPortInterface $meter,
        private LoggerInterface $logger,
        private bool $proxyEnabled,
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
                $target = $this->policy->resolve($request);
                if ($target !== null) {
                    $this->assertEarlierAdmissionPreserved($request, $target);
                }
            } catch (InvalidMethodOverrideException $throwable) {
                $outcome = 'invalid';

                throw $throwable;
            }

            if ($target === null) {
                $outcome = 'skipped';
            } else {
                $overridden = $request->withMethod($target);
                if (!$overridden instanceof ServerRequestInterface) {
                    throw new \RuntimeException('http-method-override-request-invalid');
                }

                $request = $overridden;
                $outcome = 'applied';
            }
        } finally {
            $this->finishSpan($span, $outcome);

            if ($outcome === 'applied') {
                $this->recordApplied();
            } elseif ($outcome === 'invalid') {
                $this->recordInvalid();
            }
        }

        return $handler->handle($request);
    }

    private function assertEarlierAdmissionPreserved(ServerRequestInterface $request, string $target): void
    {
        if (
            $this->corsPolicy->enabled()
            && $request->hasHeader('Origin')
            && !$this->corsPolicy->allowsMethod($target)
        ) {
            throw InvalidMethodOverrideException::invalid();
        }

        if (
            $this->httpsRedirectPolicy->enabled()
            && $this->httpsRedirectPolicy->effectiveScheme($request, $request->getUri(), $this->proxyEnabled) === 'http'
            && $this->httpsRedirectPolicy->allowsMethod($target)
        ) {
            throw InvalidMethodOverrideException::invalid();
        }
    }

    private function startSpan(): ?SpanInterface
    {
        if (!$this->tracingEnabled) {
            return null;
        }

        try {
            return $this->tracer->startSpan('http.method_override', []);
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param 'applied'|'skipped'|'invalid'|'failed' $outcome */
    private function finishSpan(?SpanInterface $span, string $outcome): void
    {
        if ($span === null) {
            return;
        }

        try {
            $span->setAttribute('outcome', $outcome);
        } catch (\Throwable) {
            // Attribute updates are isolated from the override decision.
        }

        try {
            $span->end();
        } catch (\Throwable) {
            // A span-ending failure cannot replace the override result.
        }
    }

    private function recordApplied(): void
    {
        if (!$this->metricsEnabled) {
            return;
        }

        try {
            $this->meter->increment('http.method_override.applied_total', 1, ['outcome' => 'applied']);
        } catch (\Throwable) {
            // Counter failures are isolated from the completed override decision.
        }
    }

    private function recordInvalid(): void
    {
        if ($this->metricsEnabled) {
            try {
                $this->meter->increment(
                    'http.method_override.invalid_total',
                    1,
                    ['status' => 400, 'outcome' => 'invalid'],
                );
            } catch (\Throwable) {
                // A counter failure cannot prevent propagation of the invalid decision.
            }
        }

        if ($this->accessLogEnabled) {
            try {
                $this->logger->warning(
                    'http.method_override.invalid',
                    ['status' => 400, 'outcome' => 'invalid'],
                );
            } catch (\Throwable) {
                // Logging is isolated independently of the invalid counter.
            }
        }
    }
}
