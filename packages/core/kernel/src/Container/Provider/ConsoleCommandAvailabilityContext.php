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

namespace Coretsia\Kernel\Container\Provider;

use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Container\Definition\ParameterBag;
use Coretsia\Kernel\Container\Definition\ServiceDefinition;
use Coretsia\Kernel\Container\Exception\ContainerCompileFailedException;

/**
 * Immutable Console composition membership and trusted command service origins.
 *
 * The composition boundary supplies service-registration evidence associated
 * with admitted provider-plan entries. Both source and compiled hosts use the
 * same descriptor records; this value does not discover or admit providers.
 *
 * @internal Kernel Console composition value.
 */
final readonly class ConsoleCommandAvailabilityContext implements CommandAvailabilityContextInterface
{
    private const int MAX_PROVIDER_CLASS_BYTES = 512;
    private const int MAX_DESCRIPTOR_LIST_ITEMS = 512;
    private const int MAX_DESCRIPTOR_NODES = 4096;

    /** @var non-empty-list<string> */
    private array $projectTargets;

    /**
     * @var array<string, array{
     *     kind: 'native'|'contribution'|'project-contribution'|'application',
     *     moduleId: string|null,
     *     providerClass: string,
     *     enabledTargets: list<string>
     * }>
     */
    private array $origins;

    /**
     * @param list<array{app: string}> $projectTargets
     * @param list<array{
     *     serviceId: string,
     *     kind: 'native'|'contribution'|'project-contribution'|'application',
     *     moduleId: string|null,
     *     providerClass: string,
     *     enabledTargets: list<array{app: string}>
     * }> $serviceOrigins
     *
     * @throws \InvalidArgumentException
     */
    public function __construct(array $projectTargets, array $serviceOrigins)
    {
        $targets = self::normalizeTargets($projectTargets);

        if (
            $targets === []
            || !\in_array(AppTarget::Console->value, $targets, true)
            || !\array_is_list($serviceOrigins)
            || \count($serviceOrigins) > self::MAX_DESCRIPTOR_LIST_ITEMS
        ) {
            throw self::invalid();
        }

        $origins = [];
        $providerOrigins = [];
        $ownerEnabledTargets = [];

        // Bound the literal argument tree by the existing descriptor node limit.
        $nodeCount = 2 + 2 * \count($projectTargets);

        foreach ($serviceOrigins as $record) {
            if (
                !\is_array($record)
                || \count($record) !== 5
                || !\array_key_exists('moduleId', $record)
                || !\is_string($record['serviceId'] ?? null)
                || !\is_string($record['providerClass'] ?? null)
                || !\is_array($record['enabledTargets'] ?? null)
            ) {
                throw self::invalid();
            }

            $serviceId = $record['serviceId'];
            $kind = $record['kind'] ?? null;
            $moduleId = $record['moduleId'];
            $providerClass = $record['providerClass'];

            if (
                !\in_array($kind, ['native', 'contribution', 'project-contribution', 'application'], true)
                || (($kind === 'application') !== ($moduleId === null))
                || ($moduleId !== null && (!\is_string($moduleId) || !ModuleId::isValid($moduleId)))
                || \strlen($providerClass) > self::MAX_PROVIDER_CLASS_BYTES
                || \preg_match('/\A(?:[A-Za-z_][A-Za-z0-9_]*\\\\)+[A-Za-z_][A-Za-z0-9_]*\z/D', $providerClass) !== 1
                || isset($origins[$serviceId])
            ) {
                throw self::invalid();
            }

            $enabledTargets = self::normalizeTargets($record['enabledTargets']);

            $nodeCount += 6 + 2 * \count($record['enabledTargets']);

            if (
                $nodeCount > self::MAX_DESCRIPTOR_NODES
                || \array_diff($enabledTargets, $targets) !== []
                || ($kind === 'native' && !\in_array(AppTarget::Console->value, $enabledTargets, true))
                || ($kind === 'contribution' && $enabledTargets === [])
                || ($kind === 'application' && $enabledTargets !== [AppTarget::Console->value])
            ) {
                throw self::invalid();
            }

            try {
                ServiceDefinition::serviceReference($serviceId);
            } catch (ContainerCompileFailedException) {
                throw self::invalid();
            }

            $origin = [
                'kind' => $kind,
                'moduleId' => $moduleId,
                'providerClass' => $providerClass,
                'enabledTargets' => $enabledTargets,
            ];

            $providerKey = \strtolower($providerClass);

            if (isset($providerOrigins[$providerKey]) && $providerOrigins[$providerKey] !== $origin) {
                throw self::invalid();
            }

            if ($moduleId !== null) {
                if (isset($ownerEnabledTargets[$moduleId]) && $ownerEnabledTargets[$moduleId] !== $enabledTargets) {
                    throw self::invalid();
                }

                $ownerEnabledTargets[$moduleId] = $enabledTargets;
            }

            $providerOrigins[$providerKey] = $origin;
            $origins[$serviceId] = $origin;
        }

        // Keep source construction subject to the existing compiled parameter
        // safety policy as well; do not retain or export the temporary bag.
        try {
            ParameterBag::fromArray([
                'projectTargets' => $projectTargets,
                'serviceOrigins' => $serviceOrigins,
            ]);
        } catch (ContainerCompileFailedException) {
            throw self::invalid();
        }

        \ksort($origins, \SORT_STRING);

        $this->projectTargets = $targets;
        $this->origins = $origins;
    }

    /**
     * @return non-empty-list<string>
     */
    public function projectTargets(): array
    {
        return $this->projectTargets;
    }

    /**
     * @return array{
     *     kind: 'native'|'contribution'|'project-contribution'|'application',
     *     moduleId: string|null,
     *     providerClass: string,
     *     enabledTargets: list<string>
     * }|null
     */
    public function originForService(string $serviceId): ?array
    {
        return $this->origins[$serviceId] ?? null;
    }

    /**
     * @return list<string>
     */
    private static function normalizeTargets(mixed $records): array
    {
        if (
            !\is_array($records)
            || !\array_is_list($records)
            || \count($records) > self::MAX_DESCRIPTOR_LIST_ITEMS
        ) {
            throw self::invalid();
        }

        $targets = [];

        foreach ($records as $record) {
            if (
                !\is_array($record)
                || \count($record) !== 1
                || !\is_string($record['app'] ?? null)
                || !AppTarget::isKnown($record['app'])
            ) {
                throw self::invalid();
            }

            $targets[$record['app']] = true;
        }

        \ksort($targets, \SORT_STRING);

        return \array_keys($targets);
    }

    private static function invalid(): \InvalidArgumentException
    {
        return new \InvalidArgumentException('console-command-availability-context-invalid');
    }
}
