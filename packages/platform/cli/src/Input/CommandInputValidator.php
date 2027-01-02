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

namespace Coretsia\Platform\Cli\Input;

use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Cli\Input\InputInterface;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Platform\Cli\Catalog\CommandDescriptor;
use Coretsia\Platform\Cli\Command\ListCommand;
use Coretsia\Platform\Cli\Exception\CliInputInvalidException;

/**
 * Descriptor-driven normalization and validation of CLI command input.
 *
 * Execution validates normalized input against the final available descriptor.
 * Workflow admission reuses the same validation and distinguishes unavailable
 * targets from malformed input. Command services are never resolved here;
 * owner-package and Kernel operation domain validation remain elsewhere.
 *
 * @internal
 */
final readonly class CommandInputValidator
{
    public function __construct(
        private CommandAvailabilityContextInterface $availabilityContext,
    ) {
    }

    public function normalize(CommandDescriptor $descriptor, ArgvInput $input): ArgvInput
    {
        $options = $input->options();

        foreach ($descriptor->options() as $definition) {
            if ($definition['repeatable'] !== true || $definition['value'] !== 'required') {
                continue;
            }

            $name = $definition['name'];
            if (\is_string($options[$name] ?? null)) {
                $options[$name] = [$options[$name]];
            }
        }

        return new ArgvInput(
            tokens: $input->tokens(),
            commandName: $input->commandName(),
            arguments: $input->arguments(),
            options: $options,
        );
    }

    public function validate(CommandDescriptor $descriptor, InputInterface $input): void
    {
        if (!$this->validateInput($descriptor, $input)) {
            throw CliInputInvalidException::withReason(
                CliInputInvalidException::REASON_TARGET_INVALID,
            );
        }
    }

    /**
     * Returns null only for structurally valid input with unavailable target
     * applicability. Invalid declarations retain their fixed input errors.
     */
    public function normalizeForWorkflow(CommandDescriptor $descriptor, ArgvInput $input): ?ArgvInput
    {
        $normalized = $this->normalize($descriptor, $input);

        return $this->validateInput($descriptor, $normalized) ? $normalized : null;
    }

    private function validateInput(CommandDescriptor $descriptor, InputInterface $input): bool
    {
        $this->validateArguments($descriptor->arguments(), $input->arguments());
        $this->validateOptions($descriptor->options(), $input->options());

        $scope = $descriptor->scope();

        if ($scope->kind() === 'target') {
            $selector = $scope->selector();
            $availableTargets = $descriptor->effectiveTargets();

            if ($selector === null) {
                return \in_array($scope->fixedTarget(), $availableTargets, true);
            }
        } elseif (
            $descriptor->serviceId() === ListCommand::class
            && $descriptor->name() === ListCommand::NAME
            && $input->hasOption('target')
        ) {
            // The protected ListCommand option is a presentation filter only.
            $selector = 'target';
            $availableTargets = $this->availabilityContext->projectTargets();
        } else {
            return true;
        }

        $target = $input->option($selector);

        if (!$input->hasOption($selector) || !\is_string($target) || !AppTarget::isKnown($target)) {
            throw CliInputInvalidException::withReason(
                CliInputInvalidException::REASON_TARGET_INVALID,
            );
        }

        return \in_array($target, $availableTargets, true);
    }

    /**
     * @param list<array{
     *     name: string,
     *     summary: string,
     *     required: bool,
     *     variadic: bool,
     * }> $definitions
     * @param list<string> $arguments
     */
    private function validateArguments(array $definitions, array $arguments): void
    {
        $minimum = 0;
        $maximum = \count($definitions);
        $lastIndex = $maximum - 1;

        foreach ($definitions as $index => $definition) {
            if ($definition['required']) {
                ++$minimum;
            }

            if ($definition['variadic'] && $index === $lastIndex) {
                $maximum = null;
            }
        }

        $actual = \count($arguments);

        if ($actual < $minimum || ($maximum !== null && $actual > $maximum)) {
            throw CliInputInvalidException::withReason(
                CliInputInvalidException::REASON_ARGUMENT_COUNT_INVALID,
            );
        }
    }

    /**
     * @param list<array{
     *     name: string,
     *     summary: string,
     *     value: 'none'|'required'|'optional',
     *     repeatable: bool,
     * }> $definitions
     * @param array<string, string|bool|list<string>|null> $options
     */
    private function validateOptions(array $definitions, array $options): void
    {
        /** @var array<string, array{value: 'none'|'required'|'optional', repeatable: bool}> $allowed */
        $allowed = [];

        foreach ($definitions as $definition) {
            $allowed[$definition['name']] = [
                'value' => $definition['value'],
                'repeatable' => $definition['repeatable'],
            ];
        }

        foreach ($options as $name => $value) {
            if (!isset($allowed[$name])) {
                throw CliInputInvalidException::withReason(
                    CliInputInvalidException::REASON_OPTION_UNKNOWN,
                );
            }

            $rule = $allowed[$name];

            if (\is_array($value) && !$rule['repeatable']) {
                throw CliInputInvalidException::withReason(
                    CliInputInvalidException::REASON_OPTION_REPEATED,
                );
            }

            switch ($rule['value']) {
                case 'none':
                    if ($value !== true) {
                        throw CliInputInvalidException::withReason(
                            CliInputInvalidException::REASON_OPTION_INVALID,
                        );
                    }
                    break;

                case 'required':
                    if (\is_string($value) && !$rule['repeatable']) {
                        if ($value === '') {
                            throw CliInputInvalidException::withReason(
                                CliInputInvalidException::REASON_OPTION_INVALID,
                            );
                        }
                        break;
                    }

                    if ($rule['repeatable'] && \is_array($value) && \array_is_list($value) && $value !== []) {
                        foreach ($value as $item) {
                            if (!\is_string($item) || $item === '') {
                                throw CliInputInvalidException::withReason(
                                    CliInputInvalidException::REASON_OPTION_INVALID,
                                );
                            }
                        }
                        break;
                    }

                    throw CliInputInvalidException::withReason(
                        CliInputInvalidException::REASON_OPTION_INVALID,
                    );

                case 'optional':
                    if ($value !== true && !\is_string($value)) {
                        throw CliInputInvalidException::withReason(
                            CliInputInvalidException::REASON_OPTION_INVALID,
                        );
                    }
                    break;
            }
        }
    }
}
