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

use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Foundation\Tag\TaggedService;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Platform\Cli\Exception\CliConfigInvalidException;
use Coretsia\Platform\Cli\Exception\InvalidCommandTagMetaException;

/**
 * Immutable CLI catalog view of one validated tagged command.
 *
 * Built from canonical static tag metadata validated by CommandTagSchema.
 * Effective availability is supplied separately from trusted composition
 * evidence. Catalog presentation overrides create a new instance without
 * changing command identity, static scope, availability, or input definitions.
 *
 * @phpstan-type CliArgument array{
 *     name: string,
 *     summary: string,
 *     required: bool,
 *     variadic: bool,
 * }
 * @phpstan-type CliOption array{
 *     name: string,
 *     summary: string,
 *     value: 'none'|'required'|'optional',
 *     repeatable: bool,
 * }
 *
 * @internal
 */
final readonly class CommandDescriptor
{
    /**
     * @param list<CliArgument> $arguments
     * @param list<CliOption> $options
     * @param list<string> $effectiveTargets
     */
    private function __construct(
        private string $serviceId,
        private string $name,
        private string $summary,
        private string $group,
        private bool $hidden,
        private array $arguments,
        private array $options,
        private string $executionKind,
        private CommandScope $scope,
        private array $effectiveTargets,
        private ?string $owner,
    ) {
    }

    /**
     * Creates a static descriptor through canonical tag and class validation.
     *
     * No effective availability or owner is assigned at this stage.
     *
     * @param array{
     *     name: string,
     *     summary: string,
     *     group: string,
     *     hidden: bool,
     *     arguments: list<CliArgument>,
     *     options: list<CliOption>,
     *     scope: array{
     *         kind: 'project'|'target'|'console',
     *         targets: list<array{app: string}>,
     *         selector: string|null,
     *     },
     * } $metadata
     */
    public static function fromValidatedMetadata(
        string $serviceId,
        array $metadata,
        int $priority = 0,
    ): self {
        try {
            $tagged = new TaggedService(id: $serviceId, priority: $priority, meta: $metadata);
        } catch (\Throwable) {
            throw InvalidCommandTagMetaException::withReason(
                InvalidCommandTagMetaException::REASON_SCHEMA_INVALID,
            );
        }

        $metadata = new CommandTagSchema()->canonicalMetadata($tagged);

        return new self(
            serviceId: $serviceId,
            name: $metadata['name'],
            summary: $metadata['summary'],
            group: $metadata['group'],
            hidden: $metadata['hidden'],
            arguments: $metadata['arguments'],
            options: $metadata['options'],
            executionKind: CommandTagSchema::isCompositeServiceId($serviceId) ? 'composite' : 'normal',
            scope: CommandScope::fromArray($metadata['scope']),
            effectiveTargets: [],
            owner: null,
        );
    }

    /**
     * Associates a validated static descriptor with computed availability.
     *
     * The canonical availability resolver supplies the safe owner token and
     * effective targets from trusted composition evidence. This method only
     * validates result invariants and preserves the original execution scope.
     *
     * @param list<string> $effectiveTargets
     */
    public function withAvailability(string $owner, array $effectiveTargets): self
    {
        if (
            ($owner !== 'application' && !ModuleId::isValid($owner))
            || !\array_is_list($effectiveTargets)
            || \count($effectiveTargets) > \count(AppTarget::values())
        ) {
            throw InvalidCommandTagMetaException::withReason(
                InvalidCommandTagMetaException::REASON_SCHEMA_INVALID,
            );
        }

        $targets = [];

        foreach ($effectiveTargets as $target) {
            if (!\is_string($target) || !AppTarget::isKnown($target) || isset($targets[$target])) {
                throw InvalidCommandTagMetaException::withReason(
                    InvalidCommandTagMetaException::REASON_SCHEMA_INVALID,
                );
            }

            $targets[$target] = true;
        }

        $effectiveTargets = \array_keys($targets);
        \sort($effectiveTargets, \SORT_STRING);

        if (
            ($this->scope->kind() !== 'project' && $effectiveTargets === [])
            || \array_diff($effectiveTargets, $this->scope->targets()) !== []
        ) {
            throw InvalidCommandTagMetaException::withReason(
                InvalidCommandTagMetaException::REASON_SCHEMA_INVALID,
            );
        }

        return new self(
            serviceId: $this->serviceId,
            name: $this->name,
            summary: $this->summary,
            group: $this->group,
            hidden: $this->hidden,
            arguments: $this->arguments,
            options: $this->options,
            executionKind: $this->executionKind,
            scope: $this->scope,
            effectiveTargets: $effectiveTargets,
            owner: $owner,
        );
    }

    /**
     * Creates an immutable catalog presentation overlay.
     *
     * All supplied values must have been validated by CommandOverrides.
     */
    public function withCatalogView(string $summary, string $group, bool $hidden): self
    {
        if (!CommandTagSchema::isSafeSummary($summary) || !CommandTagSchema::isValidGroup($group)) {
            throw CliConfigInvalidException::withReason(
                CliConfigInvalidException::REASON_COMMAND_OVERRIDES_INVALID,
            );
        }

        return new self(
            serviceId: $this->serviceId,
            name: $this->name,
            summary: $summary,
            group: $group,
            hidden: $hidden,
            arguments: $this->arguments,
            options: $this->options,
            executionKind: $this->executionKind,
            scope: $this->scope,
            effectiveTargets: $this->effectiveTargets,
            owner: $this->owner,
        );
    }

    public function scope(): CommandScope
    {
        return $this->scope;
    }

    /** @return list<string> */
    public function effectiveTargets(): array
    {
        return $this->effectiveTargets;
    }

    /**
     * Returns the trusted safe owner token, or null before availability
     * projection.
     */
    public function owner(): ?string
    {
        return $this->owner;
    }

    /** @return 'normal'|'composite' */
    public function executionKind(): string
    {
        return $this->executionKind;
    }

    public function serviceId(): string
    {
        return $this->serviceId;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function summary(): string
    {
        return $this->summary;
    }

    public function group(): string
    {
        return $this->group;
    }

    public function hidden(): bool
    {
        return $this->hidden;
    }

    /** @return list<CliArgument> */
    public function arguments(): array
    {
        return $this->arguments;
    }

    /** @return list<CliOption> */
    public function options(): array
    {
        return $this->options;
    }
}
