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

use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Platform\Cli\Command\CacheVerifyCommand;
use Coretsia\Platform\Cli\Command\ConfigCompileCommand;
use Coretsia\Platform\Cli\Command\ConfigDebugCommand;
use Coretsia\Platform\Cli\Command\ConfigHashCommand;
use Coretsia\Platform\Cli\Command\ConfigValidateCommand;
use Coretsia\Platform\Cli\Command\DebugModulesCommand;
use Coretsia\Platform\Cli\Command\DoctorCommand;
use Coretsia\Platform\Cli\Command\HelpCommand;
use Coretsia\Platform\Cli\Command\ListCommand;
use Coretsia\Platform\Cli\Command\WorkflowListCommand;
use Coretsia\Platform\Cli\Command\WorkflowRunCommand;
use Coretsia\Platform\Cli\Exception\InvalidCommandTagMetaException;
use Coretsia\Platform\Cli\Module\CliModule;

/**
 * Calculates command applicability from trusted Console composition evidence.
 *
 * Static execution scope remains unchanged. An available descriptor carries
 * only its safe owner token and effective targets; null means that the command
 * cannot currently be admitted to the available catalog.
 *
 * Availability does not select an execution target or establish destination
 * runtime readiness.
 *
 * @internal
 */
final readonly class CommandAvailabilityResolver
{
    private const int MAX_PROVIDER_CLASS_BYTES = 512;

    /**
     * Protected native command identities and their required scope kinds.
     *
     * @var array<string, array{serviceId: class-string, scope: 'project'|'target'}>
     */
    private const array PROTECTED_BUILT_INS = [
        'doctor' => ['serviceId' => DoctorCommand::class, 'scope' => 'project'],
        'help' => ['serviceId' => HelpCommand::class, 'scope' => 'project'],
        'list' => ['serviceId' => ListCommand::class, 'scope' => 'project'],
        'workflow:list' => ['serviceId' => WorkflowListCommand::class, 'scope' => 'project'],
        'workflow:run' => ['serviceId' => WorkflowRunCommand::class, 'scope' => 'project'],
        'debug:modules' => ['serviceId' => DebugModulesCommand::class, 'scope' => 'target'],
        'config:validate' => ['serviceId' => ConfigValidateCommand::class, 'scope' => 'target'],
        'config:debug' => ['serviceId' => ConfigDebugCommand::class, 'scope' => 'target'],
        'config:compile' => ['serviceId' => ConfigCompileCommand::class, 'scope' => 'target'],
        'config:hash' => ['serviceId' => ConfigHashCommand::class, 'scope' => 'target'],
        'cache:verify' => ['serviceId' => CacheVerifyCommand::class, 'scope' => 'target'],
    ];

    public function __construct(
        private CommandAvailabilityContextInterface $context,
    ) {
    }

    /**
     * Returns the fixed reserved identities for canonical catalog admission.
     *
     * @return array<string, class-string>
     */
    public static function reservedBuiltInServiceIds(): array
    {
        return \array_map(
            static fn (array $entry): string => $entry['serviceId'],
            self::PROTECTED_BUILT_INS,
        );
    }

    /**
     * Projects the validated static descriptor onto effective availability.
     *
     * Invalid composition evidence fails closed, including for a registration
     * that would otherwise be unavailable.
     *
     * @throws InvalidCommandTagMetaException
     */
    public function resolve(CommandDescriptor $descriptor): ?CommandDescriptor
    {
        $projectTargets = $this->context->projectTargets();
        self::assertCanonicalTargets($projectTargets);

        if (!\in_array(AppTarget::Console->value, $projectTargets, true)) {
            throw self::invalid();
        }

        $origin = self::validatedOrigin(
            $this->context->originForService($descriptor->serviceId()),
            $projectTargets,
        );
        $scope = $descriptor->scope();

        // Only a validated application origin can have a null module ID.
        $owner = $origin['moduleId'] ?? 'application';
        $builtIn = self::PROTECTED_BUILT_INS[$descriptor->name()] ?? null;

        if ($builtIn === null && \in_array($descriptor->serviceId(), self::reservedBuiltInServiceIds(), true)) {
            throw InvalidCommandTagMetaException::withReason(
                InvalidCommandTagMetaException::REASON_RESERVED_NAME,
            );
        }

        if ($builtIn !== null) {
            if (
                $builtIn['serviceId'] !== $descriptor->serviceId()
                || $origin['kind'] !== 'native'
                || $origin['moduleId'] !== CliModule::MODULE_ID
            ) {
                throw InvalidCommandTagMetaException::withReason(
                    InvalidCommandTagMetaException::REASON_RESERVED_NAME,
                );
            }

            if ($scope->kind() !== $builtIn['scope']) {
                throw self::invalid();
            }

            // Protected Kernel Ops commands remain applicable to configured
            // destinations even when their target-local resolution failed.
            $eligibleTargets = $projectTargets;
        } elseif ($origin['kind'] === 'project-contribution') {
            if ($scope->kind() !== 'project') {
                throw self::invalid();
            }

            return $descriptor->withAvailability($owner, []);
        } elseif ($origin['kind'] === 'application') {
            // Application composition is local to Console; target-scoped
            // application operations use project membership, not module enablement.
            $eligibleTargets = $projectTargets;
        } else {
            $eligibleTargets = \array_values(
                \array_intersect($projectTargets, $origin['enabledTargets']),
            );
        }

        if ($scope->kind() === 'project') {
            return $eligibleTargets === []
                ? null
                : $descriptor->withAvailability($owner, []);
        }

        $effectiveTargets = \array_values(
            \array_intersect($scope->targets(), $eligibleTargets),
        );

        return $effectiveTargets === []
            ? null
            : $descriptor->withAvailability($owner, $effectiveTargets);
    }

    /**
     * Validates the shape and invariants of the contracts-level input without
     * loading provider classes or deriving origin from command metadata.
     *
     * @param array<array-key, mixed>|null $origin
     * @param list<string> $projectTargets
     *
     * @return array{
     *     kind: 'native'|'contribution'|'project-contribution'|'application',
     *     moduleId: string|null,
     *     providerClass: string,
     *     enabledTargets: list<string>
     * }
     */
    private static function validatedOrigin(?array $origin, array $projectTargets): array
    {
        if (
            $origin === null
            || \count($origin) !== 4
            || !\array_key_exists('moduleId', $origin)
            || !\in_array(
                $origin['kind'] ?? null,
                ['native', 'contribution', 'project-contribution', 'application'],
                true,
            )
            || !\is_string($origin['providerClass'] ?? null)
            || \strlen($origin['providerClass']) > self::MAX_PROVIDER_CLASS_BYTES
            || \preg_match(
                '/\A(?:[A-Za-z_][A-Za-z0-9_]*\\\\)+[A-Za-z_][A-Za-z0-9_]*\z/D',
                $origin['providerClass'],
            ) !== 1
            || !\is_array($origin['enabledTargets'] ?? null)
        ) {
            throw self::invalid();
        }

        $kind = $origin['kind'];
        $moduleId = $origin['moduleId'];
        $enabledTargets = $origin['enabledTargets'];

        if (
            (($kind === 'application') !== ($moduleId === null))
            || ($moduleId !== null && (!\is_string($moduleId) || !ModuleId::isValid($moduleId)))
        ) {
            throw self::invalid();
        }

        self::assertCanonicalTargets($enabledTargets);

        if (
            \array_diff($enabledTargets, $projectTargets) !== []
            || ($kind === 'native' && !\in_array(AppTarget::Console->value, $enabledTargets, true))
            || ($kind === 'contribution' && $enabledTargets === [])
            || ($kind === 'application' && $enabledTargets !== [AppTarget::Console->value])
        ) {
            throw self::invalid();
        }

        return [
            'kind' => $kind,
            'moduleId' => $moduleId,
            'providerClass' => $origin['providerClass'],
            'enabledTargets' => $enabledTargets,
        ];
    }

    /**
     * @param array<array-key, mixed> $targets
     *
     * @phpstan-assert list<string> $targets
     */
    private static function assertCanonicalTargets(array $targets): void
    {
        if (!\array_is_list($targets) || \count($targets) > \count(AppTarget::values())) {
            throw self::invalid();
        }

        $previous = null;

        foreach ($targets as $target) {
            if (
                !\is_string($target)
                || !AppTarget::isKnown($target)
                || ($previous !== null && \strcmp($previous, $target) >= 0)
            ) {
                throw self::invalid();
            }

            $previous = $target;
        }
    }

    private static function invalid(): InvalidCommandTagMetaException
    {
        return InvalidCommandTagMetaException::withReason(
            InvalidCommandTagMetaException::REASON_SCHEMA_INVALID,
        );
    }
}
