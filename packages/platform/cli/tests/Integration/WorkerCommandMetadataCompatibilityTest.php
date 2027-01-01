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

namespace Coretsia\Platform\Cli\Tests\Integration;

use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Platform\Cli\Catalog\CommandTagSchema;
use Coretsia\Platform\Cli\Exception\CliInputInvalidException;
use Coretsia\Platform\Cli\Input\ArgvInputParser;
use Coretsia\Platform\Cli\Input\CommandInputValidator;
use Coretsia\Platform\Cli\Tests\Integration\Support\WorkerComposedTestCase;
use Coretsia\Platform\Worker\Console\WorkerStartCommand;

final class WorkerCommandMetadataCompatibilityTest extends WorkerComposedTestCase
{
    public function testComposedWorkerTagsMatchConstantsAndRejectOwnerUndeclaredOptions(): void
    {
        $root = self::workerConsumer();
        try {
            [, $catalog, $registry, $host] = self::composedWorkerHost($root);
            self::assertWorkerTags($catalog, $registry);

            $availability = $host->get(CommandAvailabilityContextInterface::class);
            self::assertInstanceOf(CommandAvailabilityContextInterface::class, $availability);

            $schema = new CommandTagSchema();
            $validator = new CommandInputValidator($availability);
            $parser = new ArgvInputParser();
            foreach (self::workerCommands() as $command) {
                $descriptor = $catalog->require($command::NAME);
                self::assertSame([], $command::ARGUMENTS);
                self::assertSame([], $command::OPTIONS);
                self::assertSame([], $descriptor->arguments());
                self::assertSame([], $descriptor->options());
                $reflection = new \ReflectionClass($command);
                self::assertFalse($reflection->hasConstant('MODE'));

                $scope = $reflection->getReflectionConstant('SCOPE');
                self::assertInstanceOf(\ReflectionClassConstant::class, $scope);
                self::assertTrue($scope->isPublic());
                self::assertSame('array', (string) $scope->getType());

                $expectedScope = [
                    'kind' => $command === WorkerStartCommand::class ? 'target' : 'project',
                    'selector' => null,
                    'targets' => $command === WorkerStartCommand::class
                        ? [['app' => 'worker']]
                        : [],
                ];
                $staticScope = $command::SCOPE;
                \ksort($staticScope);

                self::assertSame($expectedScope, $staticScope);
                self::assertSame($expectedScope, $descriptor->scope()->toArray());
                self::assertSame(
                    $command === WorkerStartCommand::class ? ['worker'] : [],
                    $descriptor->effectiveTargets(),
                );

                $source = (string) \file_get_contents($reflection->getFileName());
                self::assertDoesNotMatchRegularExpression(
                    '~Coretsia\\\\+Platform\\\\+Cli\b~i',
                    $source,
                );
                $tags = \array_values(
                    \array_filter(
                        $registry->all(ReservedTags::CLI_COMMAND),
                        static fn ($entry): bool => $entry->id() === $command,
                    ),
                );
                self::assertCount(1, $tags);
                self::assertSame(0, $tags[0]->priority());
                self::assertSame(
                    [
                        'arguments' => $command::ARGUMENTS,
                        'group' => $command::GROUP,
                        'hidden' => $command::HIDDEN,
                        'name' => $command::NAME,
                        'options' => $command::OPTIONS,
                        'scope' => $expectedScope,
                        'summary' => $command::SUMMARY,
                    ],
                    $tags[0]->meta(),
                );
                $validated = $schema->validate($tags[0]);
                self::assertSame($command::NAME, $validated->name());
                self::assertSame($expectedScope, $validated->scope()->toArray());
                self::assertArrayNotHasKey('mode', $tags[0]->meta());

                foreach (['--target=worker', '--mode=domain'] as $option) {
                    $parsed = $parser->parse(['coretsia', $command::NAME, $option]);
                    try {
                        $validator->validate($descriptor, $parsed->commandInput);
                        self::fail('Undeclared Worker option must be rejected before resolution.');
                    } catch (CliInputInvalidException $error) {
                        self::assertSame(
                            CliInputInvalidException::REASON_OPTION_UNKNOWN,
                            $error->reason(),
                        );
                    }
                }
                $parsed = $parser->parse([
                    'coretsia',
                    $command::NAME,
                    '--format=json',
                    '--color=never',
                ]);
                $validator->validate($descriptor, $parsed->commandInput);
                self::assertSame([], $parsed->commandInput->options());
                self::assertSame([$command::NAME], $parsed->commandInput->tokens());
                self::assertSame('json', $parsed->formatOverride);
                self::assertSame('never', $parsed->colorOverride);
            }
            $manifest = \json_decode(
                (string) \file_get_contents(
                    self::repositoryRoot() . '/packages/platform/worker/composer.json',
                ),
                true,
                512,
                \JSON_THROW_ON_ERROR,
            );

            self::assertArrayNotHasKey('coretsia/platform-cli', $manifest['require'] ?? []);
            self::assertNoWorkerImportsInCli();
        } finally {
            self::removeTree($root);
        }
    }
}
