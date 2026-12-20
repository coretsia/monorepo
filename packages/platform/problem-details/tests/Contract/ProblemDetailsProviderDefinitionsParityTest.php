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

namespace Coretsia\Platform\ProblemDetails\Tests\Contract;

use Coretsia\Contracts\Context\ContextAccessorInterface;
use Coretsia\Contracts\Observability\Errors\ErrorHandlerInterface;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionSet;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Logging\NoopLogger;
use Coretsia\Foundation\Observability\Metrics\NoopMeter;
use Coretsia\Foundation\Observability\Tracing\NoopTracer;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Container\ContainerCompiler;
use Coretsia\Platform\ProblemDetails\Adapter\ErrorDescriptorToProblemDetailsAdapter;
use Coretsia\Platform\ProblemDetails\Http\Middleware\HttpErrorHandlingMiddleware;
use Coretsia\Platform\ProblemDetails\Provider\ProblemDetailsServiceProvider;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsHtmlRenderer;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsJsonRenderer;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsRendererSelector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

final class ProblemDetailsProviderDefinitionsParityTest extends TestCase
{
    public function testProviderDefinesOnlyCanonicalServicesRequiredPortsAndOnePriorityTag(): void
    {
        $set = self::definitions();
        $operations = $set->toDescriptorStream();
        $reference = static fn (string $id): array => ContainerValueReference::service($id)->toArray();

        self::assertSame([
            ContextAccessorInterface::class,
            ErrorHandlerInterface::class,
            MeterPortInterface::class,
            ResponseFactoryInterface::class,
            StreamFactoryInterface::class,
        ], $set->requiredServiceIds());
        self::assertCount(6, $operations);
        self::assertSame([
            [
                'arguments' => [],
                'class' => ErrorDescriptorToProblemDetailsAdapter::class,
                'id' => ErrorDescriptorToProblemDetailsAdapter::class,
                'kind' => 'service.class',
                'shared' => true,
            ],
            [
                'arguments' => [],
                'class' => ProblemDetailsJsonRenderer::class,
                'id' => ProblemDetailsJsonRenderer::class,
                'kind' => 'service.class',
                'shared' => true,
            ],
            [
                'arguments' => [],
                'class' => ProblemDetailsHtmlRenderer::class,
                'id' => ProblemDetailsHtmlRenderer::class,
                'kind' => 'service.class',
                'shared' => true,
            ],
            [
                'arguments' => [
                    $reference(ContextAccessorInterface::class),
                    true,
                    true,
                ],
                'class' => ProblemDetailsRendererSelector::class,
                'id' => ProblemDetailsRendererSelector::class,
                'kind' => 'service.class',
                'shared' => true,
            ],
            [
                'arguments' => [
                    $reference(ErrorHandlerInterface::class),
                    $reference(ErrorDescriptorToProblemDetailsAdapter::class),
                    $reference(ProblemDetailsJsonRenderer::class),
                    $reference(ProblemDetailsHtmlRenderer::class),
                    $reference(ProblemDetailsRendererSelector::class),
                    $reference(ResponseFactoryInterface::class),
                    $reference(StreamFactoryInterface::class),
                    $reference(MeterPortInterface::class),
                    false,
                ],
                'class' => HttpErrorHandlingMiddleware::class,
                'id' => HttpErrorHandlingMiddleware::class,
                'kind' => 'service.class',
                'shared' => true,
            ],
            [
                'kind' => 'tag',
                'meta' => [],
                'priority' => 1000,
                'serviceId' => HttpErrorHandlingMiddleware::class,
                'tag' => ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE,
            ],
        ], $operations);

        self::assertSame('http.middleware.system_pre', ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE);
        self::assertSame([], $operations[5]['meta']);
        self::assertSame([], \array_intersect(['owner', 'path', 'mode'], \array_keys($operations[5]['meta'])));
        self::assertSame(
            1,
            \count(
                \array_filter(
                    $operations,
                    static fn (array $operation): bool => $operation['kind'] === 'tag',
                ),
            ),
        );
    }

    public function testCanonicalHttpMiddlewareCatalogOwnsSameMiddlewareAndPriority(): void
    {
        $catalog = \file_get_contents(\dirname(__DIR__, 5) . '/docs/ssot/http-middleware-catalog.md');
        self::assertIsString($catalog);
        self::assertSame(
            1,
            \substr_count(
                $catalog,
                '| `1000`   | `platform/problem-details` | '
                . '`\\Coretsia\\Platform\\ProblemDetails\\Http\\Middleware\\HttpErrorHandlingMiddleware::class` |',
            ),
        );
        self::assertStringContainsString('## Slot: `http.middleware.system_pre`', $catalog);
    }

    /**
     * @return iterable<string, array{bool, bool, bool}>
     */
    public static function enablementConfigurations(): iterable
    {
        foreach ([false, true] as $jsonEnabled) {
            foreach ([false, true] as $htmlEnabled) {
                foreach ([false, true] as $metricsEnabled) {
                    yield \sprintf(
                        'json-%d-html-%d-metrics-%d',
                        (int) $jsonEnabled,
                        (int) $htmlEnabled,
                        (int) $metricsEnabled,
                    ) => [$jsonEnabled, $htmlEnabled, $metricsEnabled];
                }
            }
        }
    }

    #[DataProvider('enablementConfigurations')]
    public function testSourceAndCompiledGraphsRetainTheSameProblemDetailsDeclarations(
        bool $jsonEnabled,
        bool $htmlEnabled,
        bool $metricsEnabled,
    ): void {
        $config = self::config();
        $config['problem_details']['renderers']['enabled']['json'] = $jsonEnabled;
        $config['problem_details']['renderers']['enabled']['html'] = $htmlEnabled;
        $config['problem_details']['metrics']['enabled'] = $metricsEnabled;

        $baseline = self::definitions();
        $providerSet = self::definitions($config);

        $expected = $baseline->toDescriptorStream();
        $expected[3]['arguments'][1] = $jsonEnabled;
        $expected[3]['arguments'][2] = $htmlEnabled;
        $expected[4]['arguments'][8] = $metricsEnabled;

        self::assertSame($expected, $providerSet->toDescriptorStream());
        self::assertSame($baseline->requiredServiceIds(), $providerSet->requiredServiceIds());
        self::assertCount(6, $providerSet->toDescriptorStream());

        $source = new ContainerBuilder($config);
        $source->applyDefinitions($providerSet);
        $sourceIds = $source->serviceIds();
        $ids = [
            ErrorDescriptorToProblemDetailsAdapter::class,
            ProblemDetailsJsonRenderer::class,
            ProblemDetailsHtmlRenderer::class,
            ProblemDetailsRendererSelector::class,
            HttpErrorHandlingMiddleware::class,
        ];
        foreach ($ids as $id) {
            self::assertContains($id, $sourceIds);
        }
        self::assertCount(1, $source->tagRegistry()->all(ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE));

        // Model-only port declarations: the HTTP owner supplies real factories at runtime.
        // This contract compares descriptors; it does not claim a runnable HTTP pipeline.
        $ports = new ContainerDefinitionBuilder();
        foreach ($providerSet->requiredServiceIds() as $id) {
            $ports->classService($id, \stdClass::class);
        }
        $merged = ContainerDefinitionSet::merge($ports->build(), $providerSet);
        $graph = new ContainerCompiler(
            new NoopTracer(),
            new NoopMeter(),
            new NoopLogger(),
            new Stopwatch(),
        )->compile($merged)->toArray();

        foreach ($providerSet->toDescriptorStream() as $operation) {
            if ($operation['kind'] !== 'service.class') {
                continue;
            }
            self::assertSame([
                'arguments' => $operation['arguments'],
                'construction' => ['class' => $operation['class']],
                'id' => $operation['id'],
                'shared' => $operation['shared'],
                'type' => 'class',
            ], $graph['services'][$operation['id']]);
        }
        self::assertSame([], $graph['aliases']);
        self::assertSame([], $graph['parameters']);
        self::assertSame([ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE], \array_keys($graph['tags']));
        self::assertSame([
            [
                'id' => HttpErrorHandlingMiddleware::class,
                'meta' => [],
                'priority' => 1000,
            ],
        ], $graph['tags'][ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE]);
        $tagged = $source->tagRegistry()->all(ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE)[0];
        self::assertSame(HttpErrorHandlingMiddleware::class, $tagged->id());
        self::assertSame(1000, $tagged->priority());
        self::assertSame([], $tagged->meta());
    }

    public function testProviderDescriptionsAreDeterministicAndContainNoRuntimeObjects(): void
    {
        $first = self::definitions();
        $second = self::definitions(self::config());
        self::assertSame($first->toDescriptorStream(), $second->toDescriptorStream());
        self::assertSame($first->requiredServiceIds(), $second->requiredServiceIds());
        self::assertSame(
            $first->toDescriptorStream(),
            ContainerDefinitionSet::fromValidatedState(
                $first->toDescriptorStream(),
                $first->requiredServiceIds(),
            )->toDescriptorStream(),
        );
        self::assertIsString(\json_encode($first->toDescriptorStream(), \JSON_THROW_ON_ERROR));
        self::assertNoRuntimeValues($first->toDescriptorStream());
    }

    /**
     * @return array<string, mixed>
     */
    private static function config(): array
    {
        return [
            'problem_details' => require \dirname(__DIR__, 2) . '/config/problem_details.php',
        ];
    }

    /**
     * @param array<string, mixed>|null $config
     */
    private static function definitions(?array $config = null): ContainerDefinitionSet
    {
        $definitions = new ContainerDefinitionBuilder();
        new ProblemDetailsServiceProvider()->define(
            $definitions,
            new ContainerDefinitionContext($config ?? self::config()),
        );

        return $definitions->build();
    }

    private static function assertNoRuntimeValues(mixed $value): void
    {
        if (\is_array($value)) {
            foreach ($value as $item) {
                self::assertNoRuntimeValues($item);
            }

            return;
        }

        self::assertTrue(
            $value === null || \is_string($value) || \is_int($value) || \is_bool($value),
            'Provider descriptors must not contain closures, runtime objects, or resources.',
        );
    }
}
