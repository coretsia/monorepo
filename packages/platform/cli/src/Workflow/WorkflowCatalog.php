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

namespace Coretsia\Platform\Cli\Workflow;

use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Exception\CliInputInvalidException;
use Coretsia\Platform\Cli\Exception\WorkflowDefinitionInvalidException;
use Coretsia\Platform\Cli\Exception\WorkflowNotFoundException;
use Coretsia\Platform\Cli\Input\CommandInputValidator;

/**
 * Immutable finalized catalog of available canonically normalized workflows.
 *
 * WorkflowSchema owns definition normalization and ordering. This catalog
 * admits complete workflows against the final CommandCatalog and shared input
 * validator without resolving any command service. Rejected workflows retain
 * only one fixed failure record for explicit lookup.
 *
 * @internal
 */
final readonly class WorkflowCatalog
{
    private const string WORKFLOW_NAME_PATTERN = '/\A[a-z][a-z0-9-]*\z/D';

    /** @var array<string, WorkflowDefinition> */
    private array $definitions;

    /** @var array<string, array{kind: 'definition'|'input', reason: string}> */
    private array $failures;

    /**
     * @param array<string, WorkflowDefinition> $definitions Canonical WorkflowSchema output
     */
    public function __construct(
        array $definitions,
        CommandCatalog $commands,
        CommandInputValidator $validator,
        WorkflowStepInputFactory $inputs,
    ) {
        $available = [];
        $failures = [];

        foreach ($definitions as $name => $definition) {
            $structuralFailure = null;
            $availabilityFailure = null;

            foreach ($definition->steps() as $step) {
                $descriptor = $commands->find($step->command());

                if ($descriptor === null) {
                    $availabilityFailure ??= [
                        'kind' => 'definition',
                        'reason' => WorkflowDefinitionInvalidException::REASON_COMMAND_UNKNOWN,
                    ];

                    continue;
                }

                if ($descriptor->executionKind() !== 'normal') {
                    $structuralFailure ??= [
                        'kind' => 'definition',
                        'reason' => WorkflowDefinitionInvalidException::REASON_COMMAND_COMPOSITE,
                    ];

                    continue;
                }

                try {
                    if ($validator->normalizeForWorkflow($descriptor, $inputs->create($step)) === null) {
                        $availabilityFailure ??= [
                            'kind' => 'input',
                            'reason' => CliInputInvalidException::REASON_TARGET_INVALID,
                        ];
                    }
                } catch (CliInputInvalidException $exception) {
                    $structuralFailure ??= [
                        'kind' => 'input',
                        'reason' => $exception->reason(),
                    ];
                }
            }

            // Structural failures take precedence over command or target
            // unavailability; each category retains its first declared failure.
            $failure = $structuralFailure ?? $availabilityFailure;

            if ($failure !== null) {
                $failures[$name] = $failure;

                continue;
            }

            $available[$name] = $definition;
        }

        $this->definitions = $available;
        $this->failures = $failures;
    }

    /** @return array<string, WorkflowDefinition> */
    public function definitions(): array
    {
        return $this->definitions;
    }

    public function require(string $name): WorkflowDefinition
    {
        if (
            $name === ''
            || \strlen($name) > 64
            || \preg_match(self::WORKFLOW_NAME_PATTERN, $name) !== 1
        ) {
            throw WorkflowNotFoundException::notFound();
        }

        $failure = $this->failures[$name] ?? null;

        if ($failure !== null) {
            throw match ($failure['kind']) {
                'definition' => WorkflowDefinitionInvalidException::withReason($failure['reason']),
                'input' => CliInputInvalidException::withReason($failure['reason']),
            };
        }

        return $this->definitions[$name] ?? throw WorkflowNotFoundException::notFound();
    }
}
