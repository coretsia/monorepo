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

namespace Coretsia\Platform\HttpApp\Tests\Unit;

use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Platform\HttpApp\Action\HandlerResolver;
use Coretsia\Platform\HttpApp\Exception\HttpAppDispatchException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HandlerResolverTest extends TestCase
{
    public function testExplicitLogicalIdentifiersAndCanonicalAliases(): void
    {
        $definitions = new ContainerDefinitionBuilder();
        $definitions->classService('action.shared', HandlerResolverInheritedAction::class);

        $ids = [
            '_',
            '_show',
            'Show.item-edit:detail',
            'show.item-edit:detail',
            'Catalog::index',
            \str_repeat('a', 256),
        ];

        foreach ($ids as $id) {
            $definitions
                ->alias($id, 'action.shared')
                ->tag(ReservedTags::HTTP_APP_ACTION, $id);
        }

        $definitions
            ->classService('direct', HandlerResolverInheritedAction::class)
            ->tag(ReservedTags::HTTP_APP_ACTION, 'direct');

        [$container, $tags] = self::runtime($definitions);
        $resolver = self::resolver($container, $tags);
        $shared = $container->get('action.shared');
        $direct = $container->get('direct');

        self::assertInstanceOf(HandlerResolverInheritedAction::class, $shared);
        self::assertInstanceOf(HandlerResolverInheritedAction::class, $direct);

        foreach ($ids as $id) {
            self::assertSame($shared, $resolver->resolve($id));
        }

        self::assertSame($direct, $resolver->resolve('direct'));
        self::assertNotSame($shared, $direct);
        self::assertSame(0, $shared->calls);
        self::assertSame(0, $direct->calls);

        $reflection = HandlerResolver::reflectAction($shared);
        self::assertSame(
            HandlerResolverParentAction::class,
            $reflection->getDeclaringClass()->getName(),
        );

        foreach (
            [
                'action.shared',
                HandlerResolverInheritedAction::class,
                'SHOW.item-edit:detail',
                ' _show',
                '_show ',
            ] as $id
        ) {
            self::assertRejected(
                static fn () => $resolver->resolve($id),
                HttpAppDispatchException::REASON_HANDLER_UNMAPPED,
            );
        }
    }

    public function testRegisteredUntaggedInvokableServiceIsNotAdmitted(): void
    {
        HandlerResolverTrackedAction::$constructed = 0;

        $definitions = new ContainerDefinitionBuilder();
        $definitions->classService(
            'action.untagged',
            HandlerResolverTrackedAction::class,
        );

        [$container, $tags] = self::runtime($definitions);
        self::assertContains('action.untagged', $container->serviceIds());

        self::assertRejected(
            static fn () => self::resolver($container, $tags)->resolve('action.untagged'),
            HttpAppDispatchException::REASON_HANDLER_UNMAPPED,
        );

        self::assertSame(0, HandlerResolverTrackedAction::$constructed);
    }

    public function testUnregisteredAutowireResolvableConcreteClassIsNotAdmitted(): void
    {
        self::ensureNonNamespacedAutowireFixture();

        HandlerResolverAutowireConcreteAction::$constructed = 0;

        $container = new Container(config: self::autowireConfig());
        self::assertTrue($container->has('HandlerResolverAutowireAction'));
        self::assertSame([], $container->serviceIds());

        self::assertRejected(
            static fn () => self::resolver($container, new TagRegistry())
                ->resolve('HandlerResolverAutowireAction'),
            HttpAppDispatchException::REASON_HANDLER_UNMAPPED,
        );

        self::assertSame([], $container->serviceIds());
        self::assertSame(0, HandlerResolverAutowireConcreteAction::$constructed);
    }

    public function testFqcnActionTagIdentifierIsInvalid(): void
    {
        HandlerResolverTrackedAction::$constructed = 0;

        $definitions = new ContainerDefinitionBuilder();
        $definitions
            ->classService(
                HandlerResolverInheritedAction::class,
                HandlerResolverTrackedAction::class,
            )
            ->tag(
                ReservedTags::HTTP_APP_ACTION,
                HandlerResolverInheritedAction::class,
            );

        [$container, $tags] = self::runtime($definitions);

        self::assertRejected(
            static fn () => self::resolver($container, $tags)
                ->resolve(HandlerResolverInheritedAction::class),
            HttpAppDispatchException::REASON_HANDLER_INVALID,
        );

        self::assertSame(0, HandlerResolverTrackedAction::$constructed);
    }

    public function testTaggedLogicalIdentifierWithoutExplicitServiceBindingIsUnavailable(): void
    {
        $definitions = new ContainerDefinitionBuilder();
        $definitions->tag(
            ReservedTags::HTTP_APP_ACTION,
            'Catalog::index',
        );

        [$container, $tags] = self::runtime($definitions);
        self::assertSame([], $container->serviceIds());

        self::assertRejected(
            static fn () => self::resolver($container, $tags)->resolve('Catalog::index'),
            HttpAppDispatchException::REASON_HANDLER_UNAVAILABLE,
        );
    }

    public function testTaggedAutowireResolvableConcreteClassRemainsUnavailableWithoutExplicitBinding(): void
    {
        self::ensureNonNamespacedAutowireFixture();

        HandlerResolverAutowireConcreteAction::$constructed = 0;

        $definitions = new ContainerDefinitionBuilder();
        $definitions->tag(
            ReservedTags::HTTP_APP_ACTION,
            'HandlerResolverAutowireAction',
        );

        [$container, $tags] = self::runtime(
            $definitions,
            self::autowireConfig(),
        );

        self::assertTrue($container->has('HandlerResolverAutowireAction'));
        self::assertSame([], $container->serviceIds());

        self::assertRejected(
            static fn () => self::resolver($container, $tags)
                ->resolve('HandlerResolverAutowireAction'),
            HttpAppDispatchException::REASON_HANDLER_UNAVAILABLE,
        );

        self::assertSame([], $container->serviceIds());
        self::assertSame(0, HandlerResolverAutowireConcreteAction::$constructed);
    }

    #[DataProvider('invalidActionTagContributions')]
    public function testInvalidActionTagContributionsFailBeforeResolvingAnyAction(
        string $taggedServiceId,
        int $priority,
        array $meta,
    ): void {
        HandlerResolverTrackedAction::$constructed = 0;

        $definitions = new ContainerDefinitionBuilder();
        $definitions
            ->classService(
                'action.selected',
                HandlerResolverTrackedAction::class,
            )
            ->tag(
                ReservedTags::HTTP_APP_ACTION,
                'action.selected',
            )
            ->tag(
                ReservedTags::HTTP_APP_ACTION,
                $taggedServiceId,
                priority: $priority,
                meta: $meta,
            );

        // Invalid contributions sort after action.selected in canonical tag order.
        [$container, $tags] = self::runtime($definitions);

        self::assertSame(
            'action.selected',
            $tags->all(ReservedTags::HTTP_APP_ACTION)[0]->id(),
        );
        self::assertRejected(
            static fn () => self::resolver($container, $tags)
                ->resolve('action.selected'),
            HttpAppDispatchException::REASON_HANDLER_INVALID,
        );

        self::assertSame(0, HandlerResolverTrackedAction::$constructed);
    }

    /** @return iterable<string, array{string, int, array<string, mixed>}> */
    public static function invalidActionTagContributions(): iterable
    {
        yield 'fqcn-identifier' => [
            'z\\HandlerResolverInvalidAction',
            0,
            [],
        ];
        yield 'invalid-logical-identifier' => [
            'z/invalid',
            0,
            [],
        ];
        yield 'non-zero-priority' => [
            'z.invalid',
            -10,
            [],
        ];
        yield 'non-empty-metadata' => [
            'z.metadata',
            0,
            ['unexpected' => true],
        ];
    }

    public function testCanonicalTagRegistryDeduplicatesFirstContribution(): void
    {
        HandlerResolverTrackedAction::$constructed = 0;

        $definitions = new ContainerDefinitionBuilder();
        $definitions
            ->classService(
                'action.first',
                HandlerResolverTrackedAction::class,
            )
            ->tag(
                ReservedTags::HTTP_APP_ACTION,
                'action.first',
            )
            ->tag(
                ReservedTags::HTTP_APP_ACTION,
                'action.first',
                priority: 100,
                meta: ['ignored' => true],
            );

        [$container, $tags] = self::runtime($definitions);
        $contributions = $tags->all(ReservedTags::HTTP_APP_ACTION);

        self::assertCount(1, $contributions);
        self::assertSame('action.first', $contributions[0]->id());
        self::assertSame(0, $contributions[0]->priority());
        self::assertSame([], $contributions[0]->meta());

        $action = self::resolver($container, $tags)->resolve('action.first');

        self::assertInstanceOf(HandlerResolverTrackedAction::class, $action);
        self::assertSame(1, HandlerResolverTrackedAction::$constructed);
    }

    public function testAliasRequiresItsOwnExplicitActionTag(): void
    {
        $definitions = new ContainerDefinitionBuilder();
        $definitions
            ->classService(
                'action.target',
                HandlerResolverInheritedAction::class,
            )
            ->alias('action.alias', 'action.target')
            ->tag(
                ReservedTags::HTTP_APP_ACTION,
                'action.target',
            );

        [$container, $tags] = self::runtime($definitions);
        $resolver = self::resolver($container, $tags);

        self::assertRejected(
            static fn () => $resolver->resolve('action.alias'),
            HttpAppDispatchException::REASON_HANDLER_UNMAPPED,
        );

        $target = $resolver->resolve('action.target');

        self::assertSame($target, $container->get('action.alias'));
    }

    public function testNonSelectedTaggedActionsAreNotResolved(): void
    {
        HandlerResolverSelectedAction::$constructed = 0;
        HandlerResolverUnselectedAction::$constructed = 0;

        $definitions = new ContainerDefinitionBuilder();
        $definitions
            ->classService(
                'action.selected',
                HandlerResolverSelectedAction::class,
            )
            ->classService(
                'action.unselected',
                HandlerResolverUnselectedAction::class,
            )
            ->tag(
                ReservedTags::HTTP_APP_ACTION,
                'action.selected',
            )
            ->tag(
                ReservedTags::HTTP_APP_ACTION,
                'action.unselected',
            );

        [$container, $tags] = self::runtime($definitions);
        $action = self::resolver($container, $tags)->resolve('action.selected');

        self::assertInstanceOf(HandlerResolverSelectedAction::class, $action);
        self::assertSame(1, HandlerResolverSelectedAction::$constructed);
        self::assertSame(0, HandlerResolverUnselectedAction::$constructed);
    }

    #[DataProvider('invalidActions')]
    public function testRejectsUnsupportedResolvedHandlersWithoutExecution(mixed $action): void
    {
        $builder = new ContainerBuilder();
        $builder->instance('private.service', $action);
        $builder->tag(
            ReservedTags::HTTP_APP_ACTION,
            'private.service',
        );

        $resolver = self::resolver(
            $builder->build(),
            $builder->tagRegistry(),
        );

        self::assertRejected(
            static fn () => $resolver->resolve('private.service'),
            HttpAppDispatchException::REASON_HANDLER_INVALID,
        );
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidActions(): iterable
    {
        yield 'null' => [null];
        yield 'scalar' => ['strlen'];
        yield 'array' => [[HandlerResolverInheritedAction::class, '__invoke']];
        yield 'object' => [new \stdClass()];
        yield 'closure' => [static fn () => self::fail('closure-executed')];
        yield 'magic-only' => [
            new class () {
                public function __call(string $name, array $arguments): never
                {
                    throw new \LogicException('magic-executed');
                }
            },
        ];
        yield 'reference' => [
            new class () {
                public function __invoke(string &$value): never
                {
                    throw new \LogicException('action-executed');
                }
            },
        ];
        yield 'variadic' => [
            new class () {
                public function __invoke(string ...$values): never
                {
                    throw new \LogicException('action-executed');
                }
            },
        ];
        yield 'union' => [
            new class () {
                public function __invoke(string|int $value): never
                {
                    throw new \LogicException('action-executed');
                }
            },
        ];
        yield 'intersection' => [
            new class () {
                public function __invoke(\Countable&\Iterator $value): never
                {
                    throw new \LogicException('action-executed');
                }
            },
        ];
    }

    public function testContainerFailureIsSanitizedAndNonSharedActionsAreNotRetained(): void
    {
        HandlerResolverFreshAction::$constructed = 0;

        $definitions = new ContainerDefinitionBuilder();
        $definitions
            ->classService(
                'broken',
                HandlerResolverBrokenAction::class,
            )
            ->classService(
                'fresh',
                HandlerResolverFreshAction::class,
                shared: false,
            )
            ->tag(
                ReservedTags::HTTP_APP_ACTION,
                'broken',
            )
            ->tag(
                ReservedTags::HTTP_APP_ACTION,
                'fresh',
            );

        [$container, $tags] = self::runtime($definitions);
        $resolver = self::resolver($container, $tags);

        self::assertSame(0, HandlerResolverFreshAction::$constructed);
        self::assertRejected(
            static fn () => $resolver->resolve('broken'),
            HttpAppDispatchException::REASON_HANDLER_UNAVAILABLE,
        );

        $first = $resolver->resolve('fresh');
        $second = $resolver->resolve('fresh');

        self::assertNotSame($first, $second);
        self::assertSame(2, HandlerResolverFreshAction::$constructed);

        $reference = \WeakReference::create($first);
        unset($first);

        self::assertNull($reference->get());

        $class = new \ReflectionClass($resolver);
        self::assertTrue($class->isReadOnly());

        $properties = \array_map(
            static fn (\ReflectionProperty $property): string => $property->getName(),
            $class->getProperties(),
        );
        \sort($properties);

        self::assertSame(['container', 'tags'], $properties);
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array{Container, TagRegistry}
     */
    private static function runtime(
        ContainerDefinitionBuilder $definitions,
        array $config = [],
    ): array {
        $builder = new ContainerBuilder($config);
        $builder->applyDefinitions($definitions->build());

        return [$builder->build(), $builder->tagRegistry()];
    }

    private static function resolver(
        Container $container,
        TagRegistry $tags,
    ): HandlerResolver {
        return new HandlerResolver($container, $tags);
    }

    private static function ensureNonNamespacedAutowireFixture(): void
    {
        if (!\class_exists('HandlerResolverAutowireAction', false)) {
            \class_alias(
                HandlerResolverAutowireConcreteAction::class,
                'HandlerResolverAutowireAction',
            );
        }
    }

    private static function assertRejected(\Closure $operation, string $reason): void
    {
        try {
            $operation();
        } catch (HttpAppDispatchException $exception) {
            self::assertSame($reason, $exception->reason());
            self::assertSame($reason, $exception->getMessage());
            self::assertNull($exception->getPrevious());

            return;
        }

        self::fail('invalid-handler-accepted');
    }

    /** @return array<string, mixed> */
    private static function autowireConfig(): array
    {
        return [
            'foundation' => [
                'container' => [
                    'autowire_concrete' => true,
                    'allow_reflection_for_concrete' => true,
                ],
            ],
        ];
    }
}

class HandlerResolverParentAction
{
    public int $calls = 0;

    public function __invoke(string $value = 'default'): string
    {
        ++$this->calls;

        return $value;
    }
}

final class HandlerResolverInheritedAction extends HandlerResolverParentAction
{
}

final class HandlerResolverTrackedAction
{
    public static int $constructed = 0;

    public function __construct()
    {
        ++self::$constructed;
    }

    public function __invoke(): string
    {
        return 'tracked';
    }
}

final class HandlerResolverAutowireConcreteAction
{
    public static int $constructed = 0;

    public function __construct()
    {
        ++self::$constructed;
    }

    public function __invoke(): string
    {
        return 'autowired';
    }
}

final class HandlerResolverSelectedAction
{
    public static int $constructed = 0;

    public function __construct()
    {
        ++self::$constructed;
    }

    public function __invoke(): string
    {
        return 'selected';
    }
}

final class HandlerResolverUnselectedAction
{
    public static int $constructed = 0;

    public function __construct()
    {
        ++self::$constructed;
    }

    public function __invoke(): string
    {
        return 'unselected';
    }
}

final class HandlerResolverBrokenAction
{
    public function __construct()
    {
        throw new \RuntimeException('private-construction-details');
    }

    public function __invoke(): never
    {
        throw new \LogicException('action-executed');
    }
}

final class HandlerResolverFreshAction
{
    public static int $constructed = 0;

    public function __construct()
    {
        ++self::$constructed;
    }

    public function __invoke(): string
    {
        return 'fresh';
    }
}
