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

namespace Coretsia\Kernel\Tests\Unit;

use Coretsia\Kernel\DependencySync\Composer\ComposerRootReconciler;
use Coretsia\Kernel\DependencySync\Exception\DependencySyncErrorCodes;
use Coretsia\Kernel\DependencySync\Exception\DependencySyncException;
use Coretsia\Kernel\DependencySync\ProjectPackagePlan;
use PHPUnit\Framework\TestCase;

final class ComposerRootReconcilerTest extends TestCase
{
    public function testPreservesProjectOwnedRootsAndAddsOnlyManagedRequirements(): void
    {
        $original = (object) [
            'require' => (object) [
                'php' => '^8.4',
                'ext-json' => '*',
                'coretsia/framework' => '^0.7.0',
                'acme/pkg' => '1.2.3',
            ],
            'require-dev' => (object) [
                'phpunit/phpunit' => '^12.0',
            ],
            'autoload' => (object) [
                'psr-4' => (object) [
                    'App\\' => 'src/',
                ],
                'classmap' => ['legacy/'],
                'files' => ['bootstrap/helpers.php'],
                'exclude-from-classmap' => ['src/Fixtures/'],
            ],
            'autoload-dev' => (object) [
                'psr-4' => (object) [
                    'App\\Tests\\' => 'tests/',
                ],
            ],
            'scripts' => (object) [
                'test' => 'phpunit',
            ],
            'extra' => (object) [
                'x' => (object) [
                    'empty' => (object) [],
                ],
            ],
        ];
        $candidate = self::copy($original);

        $result = new ComposerRootReconciler()->reconcile(
            $original,
            $candidate,
            self::plan(),
        );

        self::assertTrue($result['manifestChanged']);
        self::assertSame(
            [
                'coretsia/core-foundation' => '^0.7.0',
                'coretsia/core-kernel' => '^0.7.0',
            ],
            $result['managedRequireWrites'],
        );
        self::assertSame(
            [
                'acme/pkg' => 'require',
                'phpunit/phpunit' => 'require-dev',
            ],
            $result['protectedThirdPartyRoots'],
        );
        self::assertSame(
            '^0.7.0',
            $result['candidateDocument']->require->{'coretsia/framework'},
        );
        self::assertNotContains(
            'coretsia/framework',
            $result['candidateDocument']
                ->extra
                ->coretsia
                ->dependencySync
                ->managedRequire,
        );
        self::assertSame(
            '1.2.3',
            $result['candidateDocument']->require->{'acme/pkg'},
        );
        self::assertSame(
            '^12.0',
            $result['candidateDocument']
                ->{'require-dev'}
                ->{'phpunit/phpunit'},
        );
        self::assertSame(
            '^8.4',
            $result['candidateDocument']->require->php,
        );
        self::assertSame(
            '*',
            $result['candidateDocument']->require->{'ext-json'},
        );
        self::assertEquals(
            $original->autoload,
            $result['candidateDocument']->autoload,
        );
        self::assertEquals(
            $original->{'autoload-dev'},
            $result['candidateDocument']->{'autoload-dev'},
        );
        self::assertEquals(
            (object) ['test' => 'phpunit'],
            $result['candidateDocument']->scripts,
        );
        self::assertEquals(
            (object) ['empty' => (object) []],
            $result['candidateDocument']->extra->x,
        );
    }

    public function testShippedNyholmRequirementRemainsReplaceableProjectOwnedDependency(): void
    {
        $path = \dirname(__DIR__, 4) . '/applications/skeleton/composer.json';
        $bytes = \file_get_contents($path);

        self::assertIsString($bytes);

        $original = \json_decode(
            $bytes,
            false,
            512,
            \JSON_THROW_ON_ERROR,
        );

        self::assertInstanceOf(\stdClass::class, $original);
        self::assertSame('^1.8', $original->require->{'nyholm/psr7'});
        self::assertSame('src/', $original->autoload->{'psr-4'}->{'App\\'});

        $reconciler = new ComposerRootReconciler();
        $plan = self::plan();

        $result = $reconciler->reconcile(
            $original,
            self::copy($original),
            $plan,
        );

        $candidate = $result['candidateDocument'];
        $marker = $candidate->extra->coretsia->dependencySync;

        self::assertTrue($result['manifestChanged']);
        self::assertSame(
            ['nyholm/psr7' => 'require'],
            $result['protectedThirdPartyRoots'],
        );
        self::assertSame('^1.8', $candidate->require->{'nyholm/psr7'});
        self::assertSame(
            $plan->desiredRootRequirements(),
            $result['managedRequireWrites'],
        );
        self::assertSame(
            \array_keys($plan->desiredRootRequirements()),
            $marker->managedRequire,
        );
        self::assertSame(
            $plan->desiredRootRequirements(),
            \get_object_vars($marker->lastAppliedRequire),
        );
        self::assertNotContains('nyholm/psr7', $marker->managedRequire);
        self::assertFalse(\property_exists($marker->lastAppliedRequire, 'nyholm/psr7'));
        self::assertEquals($original->autoload, $candidate->autoload);

        // Ordinary Composer operations may replace the project-owned implementation.
        $replacement = self::copy($candidate);
        unset($replacement->require->{'nyholm/psr7'});
        $replacement->require->{'guzzlehttp/psr7'} = '^2.7';

        $reconciled = $reconciler->reconcile(
            $replacement,
            self::copy($replacement),
            $plan,
        );

        $next = $reconciled['candidateDocument'];
        $nextMarker = $next->extra->coretsia->dependencySync;

        self::assertFalse($reconciled['manifestChanged']);
        self::assertSame([], $reconciled['managedRequireWrites']);
        self::assertSame([], $reconciled['managedRequireRemovals']);
        self::assertSame(
            ['guzzlehttp/psr7' => 'require'],
            $reconciled['protectedThirdPartyRoots'],
        );
        self::assertFalse(\property_exists($next->require, 'nyholm/psr7'));
        self::assertSame('^2.7', $next->require->{'guzzlehttp/psr7'});
        self::assertNotContains('nyholm/psr7', $nextMarker->managedRequire);
        self::assertNotContains('guzzlehttp/psr7', $nextMarker->managedRequire);
        self::assertFalse(\property_exists($nextMarker->lastAppliedRequire, 'nyholm/psr7'));
        self::assertFalse(\property_exists($nextMarker->lastAppliedRequire, 'guzzlehttp/psr7'));
        self::assertEquals($marker, $nextMarker);
        self::assertEquals($original->autoload, $next->autoload);
        self::assertSame(
            \json_encode($replacement, \JSON_THROW_ON_ERROR),
            \json_encode($next, \JSON_THROW_ON_ERROR),
        );
    }

    public function testUnmarkedCoretsiaRootIsProjectOwned(): void
    {
        $original = (object) [
            'require' => (object) [
                'php' => '^8.4',
                'coretsia/framework' => '^0.7.0',
                'coretsia/platform-worker' => '^9.9',
            ],
        ];

        $result = new ComposerRootReconciler()->reconcile(
            $original,
            self::copy($original),
            self::plan(),
        );

        self::assertSame(
            '^9.9',
            $result['candidateDocument']->require->{'coretsia/platform-worker'},
        );
        self::assertNotContains(
            'coretsia/platform-worker',
            $result['managedRequireRemovals'],
        );
        self::assertArrayNotHasKey(
            'coretsia/platform-worker',
            $result['managedRequireWrites'],
        );
        self::assertNotContains(
            'coretsia/platform-worker',
            $result['candidateDocument']
                ->extra
                ->coretsia
                ->dependencySync
                ->managedRequire,
        );
    }

    public function testDesiredPackagePresentOnlyInRequireDevFailsClosed(): void
    {
        $original = (object) [
            'require' => (object) [
                'php' => '^8.4',
                'coretsia/framework' => '^0.7.0',
            ],
            'require-dev' => (object) [
                'coretsia/core-foundation' => '^0.7.0',
            ],
        ];

        $candidate = self::copy($original);

        try {
            new ComposerRootReconciler()->reconcile(
                $original,
                $candidate,
                self::plan(),
            );
            self::fail('Expected unsupported require-dev policy.');
        } catch (DependencySyncException $exception) {
            self::assertSame(
                DependencySyncErrorCodes::COMPOSER_UNSUPPORTED_POLICY,
                $exception->errorCode(),
            );
            self::assertEquals($original, $candidate);
        }
    }

    public function testEditedManagedConstraintFailsBeforeReconciliation(): void
    {
        $marker = (object) [
            'schemaVersion' => 1,
            'managedRequire' => ['coretsia/core-kernel'],
            'lastAppliedRequire' => (object) [
                'coretsia/core-kernel' => '^0.7.0',
            ],
        ];
        $original = (object) [
            'require' => (object) [
                'php' => '^8.4',
                'coretsia/core-kernel' => '^0.8.0',
            ],
            'extra' => (object) [
                'coretsia' => (object) [
                    'dependencySync' => $marker,
                ],
            ],
        ];
        $candidate = self::copy($original);

        try {
            new ComposerRootReconciler()->reconcile(
                $original,
                $candidate,
                self::plan(),
            );
            self::fail('Expected managed state conflict.');
        } catch (DependencySyncException $exception) {
            self::assertSame(
                DependencySyncErrorCodes::MANAGED_STATE_CONFLICT,
                $exception->errorCode(),
            );
            self::assertEquals($original, $candidate);
        }
    }

    public function testRemovesPreviouslyManagedRequirementThatIsNoLongerSelected(): void
    {
        $marker = (object) [
            'schemaVersion' => 1,
            'managedRequire' => ['coretsia/platform-worker'],
            'lastAppliedRequire' => (object) [
                'coretsia/platform-worker' => '^0.7.0',
            ],
        ];
        $original = (object) [
            'require' => (object) [
                'php' => '^8.4',
                'coretsia/framework' => '^0.7.0',
                'coretsia/platform-worker' => '^0.7.0',
            ],
            'extra' => (object) [
                'coretsia' => (object) [
                    'dependencySync' => $marker,
                ],
            ],
        ];

        $result = new ComposerRootReconciler()->reconcile(
            $original,
            self::copy($original),
            self::plan(),
        );

        self::assertSame(
            ['coretsia/platform-worker'],
            $result['managedRequireRemovals'],
        );
        self::assertFalse(
            \property_exists(
                $result['candidateDocument']->require,
                'coretsia/platform-worker',
            ),
        );
        self::assertSame(
            '^0.7.0',
            $result['candidateDocument']->require->{'coretsia/framework'},
        );
        self::assertNotContains(
            'coretsia/platform-worker',
            $result['candidateDocument']
                ->extra
                ->coretsia
                ->dependencySync
                ->managedRequire,
        );
        self::assertFalse(
            \property_exists(
                $result['candidateDocument']
                    ->extra
                    ->coretsia
                    ->dependencySync
                    ->lastAppliedRequire,
                'coretsia/platform-worker',
            ),
        );
    }

    public function testMarkerReferringToAbsentManagedRootFailsClosed(): void
    {
        $original = (object) [
            'require' => (object) [
                'php' => '^8.4',
            ],
            'extra' => (object) [
                'coretsia' => (object) [
                    'dependencySync' => (object) [
                        'schemaVersion' => 1,
                        'managedRequire' => ['coretsia/core-kernel'],
                        'lastAppliedRequire' => (object) [
                            'coretsia/core-kernel' => '^0.7.0',
                        ],
                    ],
                ],
            ],
        ];

        $candidate = self::copy($original);

        try {
            new ComposerRootReconciler()->reconcile(
                $original,
                $candidate,
                self::plan(),
            );
            self::fail('Expected invalid managed state.');
        } catch (DependencySyncException $exception) {
            self::assertSame(
                DependencySyncErrorCodes::MANAGED_STATE_INVALID,
                $exception->errorCode(),
            );
            self::assertEquals($original, $candidate);
        }
    }

    public function testEditedManagedConstraintFailsBeforeRemoval(): void
    {
        $marker = (object) [
            'schemaVersion' => 1,
            'managedRequire' => ['coretsia/platform-worker'],
            'lastAppliedRequire' => (object) [
                'coretsia/platform-worker' => '^0.7.0',
            ],
        ];
        $original = (object) [
            'require' => (object) [
                'php' => '^8.4',
                'coretsia/platform-worker' => '^0.8.0',
            ],
            'extra' => (object) [
                'coretsia' => (object) [
                    'dependencySync' => $marker,
                ],
            ],
        ];
        $candidate = self::copy($original);

        try {
            new ComposerRootReconciler()->reconcile(
                $original,
                $candidate,
                self::plan(),
            );
            self::fail('Expected managed state conflict.');
        } catch (DependencySyncException $exception) {
            self::assertSame(
                DependencySyncErrorCodes::MANAGED_STATE_CONFLICT,
                $exception->errorCode(),
            );
            self::assertEquals($original, $candidate);
        }
    }

    public function testInvalidMarkerSchemaFailsClosed(): void
    {
        $original = (object) [
            'require' => (object) [
                'php' => '^8.4',
                'coretsia/core-kernel' => '^0.7.0',
            ],
            'extra' => (object) [
                'coretsia' => (object) [
                    'dependencySync' => (object) [
                        'schemaVersion' => 2,
                        'managedRequire' => ['coretsia/core-kernel'],
                        'lastAppliedRequire' => (object) [
                            'coretsia/core-kernel' => '^0.7.0',
                        ],
                    ],
                ],
            ],
        ];
        $candidate = self::copy($original);

        try {
            new ComposerRootReconciler()->reconcile(
                $original,
                $candidate,
                self::plan(),
            );
            self::fail('Expected invalid managed state.');
        } catch (DependencySyncException $exception) {
            self::assertSame(
                DependencySyncErrorCodes::MANAGED_STATE_INVALID,
                $exception->errorCode(),
            );
            self::assertEquals($original, $candidate);
        }
    }

    public function testBootstrapIdentityChangesDoNotRewriteComposerRequirements(): void
    {
        $manifest = (object) [
            'require' => (object) [
                'php' => '^8.4',
                'coretsia/framework' => '^0.7.0',
                'acme/project-owned' => '^1.2',
            ],
            'require-dev' => (object) [
                'phpunit/phpunit' => '^12.0',
            ],
        ];
        $baselinePlan = self::plan();
        $changed = self::planWithBootstrapIdentity('production', 'allow_system');

        self::assertFalse($baselinePlan->equals($changed));
        self::assertSame($baselinePlan->desiredRootRequirements(), $changed->desiredRootRequirements());

        $reconciler = new ComposerRootReconciler();
        $baseline = $reconciler->reconcile($manifest, self::copy($manifest), $baselinePlan);
        $different = $reconciler->reconcile($manifest, self::copy($manifest), $changed);

        self::assertSame($baseline['manifestChanged'], $different['manifestChanged']);
        self::assertSame($baseline['managedRequireWrites'], $different['managedRequireWrites']);
        self::assertSame($baseline['managedRequireRemovals'], $different['managedRequireRemovals']);
        self::assertSame($baseline['protectedThirdPartyRoots'], $different['protectedThirdPartyRoots']);
        self::assertEquals($baseline['candidateDocument'], $different['candidateDocument']);
        self::assertSame('^1.2', $different['candidateDocument']->require->{'acme/project-owned'});
        self::assertSame('^12.0', $different['candidateDocument']->{'require-dev'}->{'phpunit/phpunit'});
        self::assertFalse(
            \property_exists(
                $different['candidateDocument']->extra->coretsia->dependencySync,
                'bootstrapInstallationIdentity',
            ),
        );
    }

    private static function planWithBootstrapIdentity(string $appEnv, string $policy): ProjectPackagePlan
    {
        $plan = self::plan();
        $identity = $plan->bootstrapInstallationIdentity();
        $identity['appEnv'] = $appEnv;
        $identity['envSourcePolicy'] = $policy;

        return new ProjectPackagePlan(
            applications: $plan->applications(),
            effectivePresetsByTarget: $plan->effectivePresetsByTarget(),
            fixedPresetByTarget: $plan->fixedPresetByTarget(),
            enabledModuleIdsByTarget: $plan->enabledModuleIdsByTarget(),
            excludedModuleIdsByTarget: $plan->excludedModuleIdsByTarget(),
            unionModuleIds: $plan->unionModuleIds(),
            expectedModuleMetadataById: $plan->expectedModuleMetadataById(),
            desiredRootRequirements: $plan->desiredRootRequirements(),
            bootstrapInstallationIdentity: $identity,
        );
    }

    private static function plan(): ProjectPackagePlan
    {
        return new ProjectPackagePlan(
            applications: ['web'],
            effectivePresetsByTarget: ['web' => 'micro'],
            fixedPresetByTarget: [],
            enabledModuleIdsByTarget: [
                'web' => ['core.foundation', 'core.kernel'],
            ],
            excludedModuleIdsByTarget: ['web' => []],
            unionModuleIds: ['core.foundation', 'core.kernel'],
            expectedModuleMetadataById: [
                'core.foundation' => [
                    'composerName' => 'coretsia/core-foundation',
                    'requires' => [],
                    'conflicts' => [],
                ],
                'core.kernel' => [
                    'composerName' => 'coretsia/core-kernel',
                    'requires' => ['core.foundation'],
                    'conflicts' => [],
                ],
            ],
            desiredRootRequirements: [
                'coretsia/core-foundation' => '^0.7.0',
                'coretsia/core-kernel' => '^0.7.0',
            ],
            bootstrapInstallationIdentity: [
                'appEnv' => 'local',
                'envSourcePolicy' => 'strict_dotenv',
                'presets' => ['web' => 'micro'],
                'moduleOverrides' => [],
            ],
        );
    }

    private static function copy(\stdClass $value): \stdClass
    {
        $copy = \unserialize(\serialize($value));

        self::assertInstanceOf(\stdClass::class, $copy);

        return $copy;
    }
}
