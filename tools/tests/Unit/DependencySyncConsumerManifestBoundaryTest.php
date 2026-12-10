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

namespace Coretsia\Tools\Tests\Unit;

use Coretsia\Tools\Support\ReleaseLine;
use PHPUnit\Framework\TestCase;

final class DependencySyncConsumerManifestBoundaryTest extends TestCase
{
    public function testSkeletonManifestRemainsMinimalAndSyncAddsNoMonorepoRepositoryContract(): void
    {
        $repoRoot = \dirname(__DIR__, 3);
        $manifest = \json_decode(
            (string) \file_get_contents($repoRoot . '/packages/applications/skeleton/composer.json'),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );

        $require = $manifest['require'] ?? null;

        self::assertIsArray($require);
        $publicConstraint = ReleaseLine::fromFile(
            $repoRoot . '/tools/release/release-line.json',
        )->publicConstraint();

        self::assertCount(3, $require);
        self::assertSame('^8.4', $require['php'] ?? null);
        self::assertSame($publicConstraint, $require['coretsia/framework'] ?? null);
        self::assertSame('^1.8', $require['nyholm/psr7'] ?? null);
        self::assertArrayNotHasKey('repositories', $manifest);

        $framework = \json_decode(
            (string) \file_get_contents($repoRoot . '/packages/framework/composer.json'),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );

        $frameworkRequire = $framework['require'] ?? null;

        self::assertSame('metapackage', $framework['type'] ?? null);
        self::assertIsArray($frameworkRequire);
        self::assertCount(2, $frameworkRequire);
        self::assertSame('^8.4', $frameworkRequire['php'] ?? null);
        self::assertSame(
            $publicConstraint,
            $frameworkRequire['coretsia/core-kernel'] ?? null,
        );
        self::assertArrayNotHasKey('nyholm/psr7', $frameworkRequire);

        $http = \json_decode(
            (string) \file_get_contents($repoRoot . '/packages/platform/http/composer.json'),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );

        self::assertIsArray($http['require'] ?? null);
        self::assertArrayNotHasKey('nyholm/psr7', $http['require']);

        $script = \file_get_contents($repoRoot . '/packages/applications/skeleton/bin/dependency-sync.php');

        self::assertIsString($script);
        self::assertStringNotContainsString('repositories', $script);
        self::assertStringNotContainsString('packages/', $script);
        self::assertStringNotContainsString('tools/', $script);
    }
}
