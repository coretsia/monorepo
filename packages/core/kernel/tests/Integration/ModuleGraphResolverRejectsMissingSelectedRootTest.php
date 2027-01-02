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

namespace Coretsia\Kernel\Tests\Integration;

use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Module\Exception\ModuleErrorCodes;
use Coretsia\Kernel\Module\Exception\ModuleRequiredMissingException;
use Coretsia\Kernel\Module\ModePresetSchemaValidator;
use Coretsia\Kernel\Module\ModuleGraphResolver;
use Coretsia\Kernel\Module\ModuleIdSetNormalizer;
use Coretsia\Kernel\Module\ModuleSelection;
use Coretsia\Kernel\Module\ModuleSelectionFactory;
use Coretsia\Kernel\Module\ResolvedModuleOverrides;
use Coretsia\Kernel\Module\TopologicalSorter;
use Coretsia\Kernel\Tests\Support\ModeInfrastructureTestSupport;
use PHPUnit\Framework\TestCase;

final class ModuleGraphResolverRejectsMissingSelectedRootTest extends TestCase
{
    public function testMissingCanonicalLoggingRootFailsClosedDuringPlanning(): void
    {
        $preset = new ModePresetSchemaValidator()->validate(
            'micro',
            require \dirname(__DIR__, 2) . '/resources/modes/micro.php',
        );
        $selection = new ModuleSelectionFactory(new ModuleIdSetNormalizer())->create(
            $preset,
            new ResolvedModuleOverrides([], []),
            AppTarget::Web,
        );
        $manifest = ModeInfrastructureTestSupport::manifest([
            ModeInfrastructureTestSupport::descriptor('core.foundation'),
            ModeInfrastructureTestSupport::descriptor('core.kernel', ['core.foundation']),
            ModeInfrastructureTestSupport::descriptor('platform.cli', [
                'core.kernel',
                'platform.errors',
                'platform.redaction',
            ]),
            ModeInfrastructureTestSupport::descriptor('platform.errors', [
                'core.foundation',
                'platform.redaction',
            ]),
            ModeInfrastructureTestSupport::descriptor('platform.http', [
                'core.foundation',
                'core.kernel',
            ]),
            ModeInfrastructureTestSupport::descriptor('platform.http-app', [
                'core.foundation',
                'platform.errors',
                'platform.http',
                'platform.problem-details',
                'platform.routing',
            ]),
            ModeInfrastructureTestSupport::descriptor('platform.problem-details', [
                'core.foundation',
                'platform.errors',
            ]),
            ModeInfrastructureTestSupport::descriptor('platform.redaction', ['core.foundation']),
            ModeInfrastructureTestSupport::descriptor('platform.routing', [
                'core.foundation',
                'core.kernel',
                'platform.redaction',
            ]),
        ]);

        try {
            new ModuleGraphResolver(new TopologicalSorter())->resolve(
                app: 'web',
                installed: $manifest,
                selection: $selection,
            );
            self::fail('Missing selected platform.logging must fail during module planning.');
        } catch (ModuleRequiredMissingException $exception) {
            self::assertSame(ModuleErrorCodes::CORETSIA_MODULE_REQUIRED_MISSING, $exception->errorCode());
            self::assertSame(
                ModuleRequiredMissingException::REASON_SELECTED_ROOT_MODULE_MISSING,
                $exception->reason(),
            );
            self::assertSame(['missingModuleId' => 'platform.logging'], $exception->context());
        }
    }

    public function testMultipleMissingRootsFailWithSmallestIdRegardlessOfInputOrder(): void
    {
        $manifest = ModeInfrastructureTestSupport::manifest(
            [ModeInfrastructureTestSupport::descriptor('core.foundation')],
        );
        foreach ([['platform.worker', 'platform.http'], ['platform.http', 'platform.worker']] as $order) {
            $ids = ModeInfrastructureTestSupport::ids($order);
            \usort($ids, static fn ($a, $b): int => \strcmp($a->value(), $b->value()));
            try {
                new ModuleGraphResolver(new TopologicalSorter())->resolve(
                    app: 'api',
                    installed: $manifest,
                    selection: new ModuleSelection($ids, []),
                );
                self::fail('Selected root absent from installed manifest must fail.');
            } catch (ModuleRequiredMissingException $exception) {
                self::assertSame(
                    ModuleRequiredMissingException::REASON_SELECTED_ROOT_MODULE_MISSING,
                    $exception->reason(),
                );
                self::assertSame(['missingModuleId' => 'platform.http'], $exception->context());
            }
        }
    }
}
