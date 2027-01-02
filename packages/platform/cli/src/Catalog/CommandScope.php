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

namespace Coretsia\Platform\Cli\Catalog;

use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Platform\Cli\Exception\InvalidCommandTagMetaException;

/**
 * Immutable validated static execution scope of a tagged command.
 *
 * Static targets retain their descriptor-safe record representation in
 * canonical metadata. Runtime consumers receive the declared target tokens,
 * independently of the command's effective availability.
 *
 * CommandTagSchema owns selector admission against the command's declared
 * options. This value neither calculates availability nor selects a target
 * from project membership or runtime state.
 *
 * @internal
 */
final readonly class CommandScope
{
    /**
     * @param 'project'|'target'|'console' $kind
     * @param list<array{app: string}> $targetRecords
     */
    private function __construct(
        private string $kind,
        private array $targetRecords,
        private ?string $selector,
    ) {
    }

    /**
     * Validates and canonicalizes an untrusted static scope declaration.
     *
     * @throws InvalidCommandTagMetaException
     */
    public static function fromArray(mixed $scope): self
    {
        if (
            !\is_array($scope)
            || \count($scope) !== 3
            || !\array_key_exists('kind', $scope)
            || !\array_key_exists('targets', $scope)
            || !\array_key_exists('selector', $scope)
        ) {
            throw self::invalid();
        }

        $kind = $scope['kind'];
        $rawTargets = $scope['targets'];
        $selector = $scope['selector'];

        if (
            !\is_string($kind)
            || !\in_array($kind, ['project', 'target', 'console'], true)
            || !\is_array($rawTargets)
            || !\array_is_list($rawTargets)
            || \count($rawTargets) > \count(AppTarget::values())
            || ($selector !== null && (
                !\is_string($selector)
                    || $kind !== 'target'
                    || !CommandTagSchema::isValidGroup($selector)
            ))
        ) {
            throw self::invalid();
        }

        $targets = [];

        foreach ($rawTargets as $record) {
            if (
                !\is_array($record)
                || \array_keys($record) !== ['app']
                || !\is_string($record['app'])
                || !AppTarget::isKnown($record['app'])
                || isset($targets[$record['app']])
            ) {
                throw self::invalid();
            }

            $targets[$record['app']] = ['app' => $record['app']];
        }

        $targetKeys = \array_keys($targets);
        \sort($targetKeys, \SORT_STRING);

        $targetRecords = [];
        foreach ($targetKeys as $targetKey) {
            $targetRecords[] = $targets[$targetKey];
        }

        if (
            ($kind === 'project' && $targetRecords !== [])
            || ($kind === 'console' && $targetRecords !== [['app' => AppTarget::Console->value]])
            || ($kind === 'target' && (
                $targetRecords === []
                    || ($selector === null && \count($targetRecords) !== 1)
            ))
        ) {
            throw self::invalid();
        }

        return new self($kind, $targetRecords, $selector);
    }

    /** @return 'project'|'target'|'console' */
    public function kind(): string
    {
        return $this->kind;
    }

    /**
     * Returns the normalized static target tokens, not effective targets.
     *
     * @return list<string>
     */
    public function targets(): array
    {
        return \array_map(
            static fn (array $record): string => $record['app'],
            $this->targetRecords,
        );
    }

    public function selector(): ?string
    {
        return $this->selector;
    }

    /**
     * Returns the statically fixed execution target for target scope only.
     */
    public function fixedTarget(): ?string
    {
        return $this->kind === 'target' && $this->selector === null
            ? $this->targetRecords[0]['app']
            : null;
    }

    /**
     * Returns descriptor-safe metadata in canonical byte order.
     *
     * @return array{
     *     kind: 'project'|'target'|'console',
     *     selector: string|null,
     *     targets: list<array{app: string}>
     * }
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind,
            'selector' => $this->selector,
            'targets' => $this->targetRecords,
        ];
    }

    private static function invalid(): InvalidCommandTagMetaException
    {
        return InvalidCommandTagMetaException::withReason(
            InvalidCommandTagMetaException::REASON_SCHEMA_INVALID,
        );
    }
}
