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

use Coretsia\Foundation\Filesystem\ScopedFileLock;
use Coretsia\Kernel\DependencySync\Composer\ComposerManifestStore;
use Coretsia\Kernel\DependencySync\Exception\DependencySyncErrorCodes;
use Coretsia\Kernel\DependencySync\Exception\DependencySyncException;
use PHPUnit\Framework\TestCase;

final class ComposerManifestStoreTest extends TestCase
{
    public function testReadsAndEncodesManifestWithoutChangingJsonObjectSemantics(): void
    {
        $root = self::root();

        try {
            $bytes = "{\n"
                . "  \"require\": {\"php\": \"^8.4\"},\n"
                . "  \"extra\": {\n"
                . "    \"numericObject\": {\n"
                . "      \"01\": \"leading\",\n"
                . "      \"123\": \"integer-looking\"\n"
                . "    },\n"
                . "    \"emptyObject\": {},\n"
                . "    \"emptyList\": [],\n"
                . "    \"float\": 1.25\n"
                . "  }\n"
                . "}\n";

            \file_put_contents($root . '/composer.json', $bytes);

            $store = new ComposerManifestStore();
            $manifest = $store->readManifest($root);
            $encoded = $store->encodeManifest($manifest['document']);
            $decoded = \json_decode(
                $encoded,
                false,
                512,
                \JSON_THROW_ON_ERROR,
            );

            self::assertInstanceOf(
                \stdClass::class,
                $decoded->extra->emptyObject,
            );
            self::assertSame([], $decoded->extra->emptyList);
            self::assertSame(1.25, $decoded->extra->float);
            self::assertInstanceOf(
                \stdClass::class,
                $decoded->extra->numericObject,
            );
            self::assertSame(
                'leading',
                $decoded->extra->numericObject->{'01'},
            );
            self::assertSame(
                'integer-looking',
                $decoded->extra->numericObject->{'123'},
            );
            self::assertStringStartsWith('sha256:', $manifest['identity']);
        } finally {
            self::remove($root);
        }
    }

    public function testRejectsDuplicateKeysMalformedJsonAndUnsafeNumbers(): void
    {
        $root = self::root();

        try {
            $store = new ComposerManifestStore();

            foreach (
                [
                    '{"require":{},"require":{}}',
                    '{"require":{},"extra":{"x":1,"x":2}}',
                    '{"require":{},"requ\u0069re":{}}',
                    "{\"require\":{},\"x\":\"\xFF\"}",
                    '{"require":',
                    '{"require":{},"x":1e400}',
                    '{"require":{},"x":9223372036854775808}',
                ] as $bytes
            ) {
                \file_put_contents($root . '/composer.json', $bytes);

                try {
                    $store->readManifest($root);
                    self::fail('Expected invalid Composer manifest.');
                } catch (DependencySyncException $exception) {
                    self::assertSame(
                        DependencySyncErrorCodes::COMPOSER_MANIFEST_INVALID,
                        $exception->errorCode(),
                    );
                }
            }
        } finally {
            self::remove($root);
        }
    }

    public function testComposerLockRejectsDuplicateKeysAndUnsafeNumbersWithExistingErrorMapping(): void
    {
        $root = self::root();

        try {
            $store = new ComposerManifestStore();

            foreach (
                [
                    '{"packages":[],"packages":[]}',
                    '{"packages":[],"pack\u0061ges":[]}',
                    '{"packages":[],"extra":{"secret":1,"secret":2}}',
                    '{"packages":[],"extra":{"secret":1,"secr\u0065t":2}}',
                    '{"packages":[],"extra":{"unsafe":1e400}}',
                    '{"packages":[],"extra":{"unsafe":9223372036854775808}}',
                    '{"packages":',
                    '[{"packages":[]}]',
                ] as $bytes
            ) {
                \file_put_contents($root . '/composer.lock', $bytes);

                try {
                    $store->readLockState($root);
                    self::fail('Invalid Composer lock must fail closed.');
                } catch (DependencySyncException $exception) {
                    self::assertSame(DependencySyncErrorCodes::COMPOSER_LOCK_STALE, $exception->errorCode());
                    self::assertStringNotContainsString('secret', $exception->getMessage());
                }
            }

            \file_put_contents($root . '/composer.lock', '{"packages":[],"extra":{"float":1.25,"empty":{}}}');
            $valid = $store->readLockState($root);

            self::assertIsArray($valid);
            self::assertSame(1.25, $valid['document']->extra->float);
            self::assertInstanceOf(\stdClass::class, $valid['document']->extra->empty);
        } finally {
            self::remove($root);
        }
    }

    public function testRejectsComposerJsonSymlinkSwitch(): void
    {
        $root = self::root();

        try {
            $manifestPath = $root . '/composer.json';
            $target = $root . '/actual.json';
            $store = new ComposerManifestStore();

            \file_put_contents($manifestPath, '{"require":{"php":"^8.4"}}');
            $store->readManifest($root);

            self::assertTrue(\unlink($manifestPath));
            \file_put_contents($target, '{"require":{"php":"^8.4"}}');

            if (
                !\function_exists('symlink')
                || !@\symlink($target, $manifestPath)
            ) {
                $method = new \ReflectionMethod(ComposerManifestStore::class, 'readRequiredDocument');
                $path = $method->getFileName();

                self::assertIsString($path);

                $lines = \file($path);

                self::assertIsArray($lines);

                $source = \implode(
                    '',
                    \array_slice(
                        $lines,
                        $method->getStartLine() - 1,
                        $method->getEndLine() - $method->getStartLine() + 1,
                    ),
                );

                self::assertStringContainsString('\is_link($path)', $source);

                return;
            }

            try {
                $store->readManifest($root);
                self::fail('Expected symlink manifest rejection.');
            } catch (DependencySyncException $exception) {
                self::assertSame(
                    DependencySyncErrorCodes::COMPOSER_MANIFEST_INVALID,
                    $exception->errorCode(),
                );
            }
        } finally {
            self::remove($root);
        }
    }

    public function testDuplicateRecoveryReceiptIdentityPreservesExistingSnapshotBytes(): void
    {
        $root = self::root();

        try {
            self::assertTrue(\mkdir($root . '/var'));

            $store = new ComposerManifestStore();
            $manifestBytes = "{\"require\":{\"php\":\"^8.4\"}}\n";
            $lockBytes = "{\"packages\":[],\"packages-dev\":[]}\n";

            $store->writeRecoverySnapshot(
                $root,
                'existing-receipt',
                $manifestBytes,
                $lockBytes,
            );

            $recovery = $root . '/var/dependency-sync/recovery';
            $receipt = $recovery . '/existing-receipt';

            self::assertSame(
                ['existing-receipt'],
                $store->inspectRecoveryStorage($root),
            );

            $before = self::recoveryTree($recovery);

            self::assertRecoveryStorageFailure(
                static fn () => $store->writeRecoverySnapshot(
                    $root,
                    'existing-receipt',
                    "{\"require\":{}}\n",
                    "{\"packages\":[]}\n",
                ),
            );

            self::assertSame($before, self::recoveryTree($recovery));
            self::assertSame(
                $manifestBytes,
                \file_get_contents($receipt . '/composer.json.original'),
            );
            self::assertSame(
                $lockBytes,
                \file_get_contents($receipt . '/composer.lock.original'),
            );
            self::assertSame(
                ['existing-receipt'],
                $store->inspectRecoveryStorage($root),
            );
            self::assertSame($before, self::recoveryTree($recovery));

            $store->discardRecoverySnapshot($root, 'existing-receipt');

            self::assertDirectoryDoesNotExist($recovery);
            self::assertDirectoryDoesNotExist($root . '/var/dependency-sync');
            self::assertDirectoryExists($root . '/var');
        } finally {
            self::remove($root);
        }
    }

    public function testFailedSnapshotWriteCleansOnlyReceiptCreatedByCurrentInvocation(): void
    {
        $root = self::root();

        try {
            self::assertTrue(\mkdir($root . '/var'));

            $store = new ComposerManifestStore();

            $store->writeRecoverySnapshot(
                $root,
                'retained',
                "{\"require\":{\"php\":\"^8.4\"}}\n",
                "{\"packages\":[]}\n",
            );

            $recovery = $root . '/var/dependency-sync/recovery';
            $before = self::recoveryTree($recovery);
            $autoloadPath = \dirname(__DIR__, 5) . '/vendor/autoload.php';
            $scriptPath = $root . '/recovery-write-failure.php';

            self::assertFileExists($autoloadPath);

            $script = <<<'PHP'
<?php

declare(strict_types=1);

use Coretsia\Kernel\DependencySync\Composer\ComposerManifestStore;
use Coretsia\Kernel\DependencySync\Exception\DependencySyncErrorCodes;
use Coretsia\Kernel\DependencySync\Exception\DependencySyncException;

if (\function_exists('fsync')) {
    exit(91);
}

if (!\function_exists('fsync')) {
    function fsync($stream): bool
    {
        $metadata = \stream_get_meta_data($stream);
        $bytes = \file_get_contents($metadata['uri']);

        if (!\is_string($bytes)) {
            exit(92);
        }

        \fwrite(STDOUT, $bytes);

        return false;
    }
}

require $argv[1];

try {
    new ComposerManifestStore()->writeRecoverySnapshot(
        $argv[2],
        'incomplete',
        "{\"require\":{}}\n",
        "{\"packages\":[]}\n",
    );

    exit(93);
} catch (DependencySyncException $exception) {
    exit(
        $exception->errorCode() === DependencySyncErrorCodes::RECOVERY_STORAGE_FAILED
            ? 0
            : 94,
    );
}
PHP;

            self::assertIsInt(\file_put_contents($scriptPath, $script));

            $process = \proc_open(
                [
                    \PHP_BINARY,
                    '-d',
                    'disable_functions=fsync',
                    $scriptPath,
                    $autoloadPath,
                    $root,
                ],
                [
                    0 => ['pipe', 'r'],
                    1 => ['file', $root . '/snapshot-stdout', 'w'],
                    2 => ['file', $root . '/snapshot-stderr', 'w'],
                ],
                $pipes,
                $root,
                null,
                ['bypass_shell' => true],
            );

            self::assertIsResource($process);

            \fclose($pipes[0]);

            $exitCode = \proc_close($process);

            self::assertSame(
                0,
                $exitCode,
                (string) \file_get_contents($root . '/snapshot-stderr'),
            );
            self::assertSame(
                "{\"require\":{}}\n",
                \file_get_contents($root . '/snapshot-stdout'),
            );

            self::assertDirectoryDoesNotExist($recovery . '/incomplete');
            self::assertSame($before, self::recoveryTree($recovery));
            self::assertSame(['retained'], $store->inspectRecoveryStorage($root));

            $store->discardRecoverySnapshot($root, 'retained');

            self::assertDirectoryDoesNotExist($recovery);
            self::assertDirectoryDoesNotExist($root . '/var/dependency-sync');
            self::assertDirectoryExists($root . '/var');
        } finally {
            self::remove($root);
        }
    }

    public function testInspectionAndDiscardRejectTheSameMalformedReceiptStructures(): void
    {
        foreach (
            [
                'missing-manifest',
                'unexpected-entry',
                'directory-snapshot',
                'file-receipt',
                'invalid-receipt-id',
            ] as $case
        ) {
            $root = self::root();

            try {
                self::assertTrue(\mkdir($root . '/var'));

                $store = new ComposerManifestStore();

                $store->writeRecoverySnapshot(
                    $root,
                    'a-valid',
                    "{\"require\":{}}\n",
                    "{\"packages\":[]}\n",
                );

                $recovery = $root . '/var/dependency-sync/recovery';
                $receiptId = $case === 'invalid-receipt-id'
                    ? 'z.invalid'
                    : 'z-invalid';
                $receipt = $recovery . '/' . $receiptId;

                if ($case === 'file-receipt') {
                    self::assertIsInt(
                        \file_put_contents($receipt, 'unexpected recovery entry'),
                    );
                } else {
                    self::assertTrue(\mkdir($receipt));

                    if ($case !== 'missing-manifest') {
                        self::assertIsInt(
                            \file_put_contents(
                                $receipt . '/composer.json.original',
                                "{\"require\":{}}\n",
                            ),
                        );
                    }

                    if ($case === 'directory-snapshot') {
                        self::assertTrue(
                            \mkdir($receipt . '/composer.lock.original'),
                        );
                    } else {
                        self::assertIsInt(
                            \file_put_contents(
                                $receipt . '/composer.lock.original',
                                "{\"packages\":[]}\n",
                            ),
                        );
                    }

                    if ($case === 'unexpected-entry') {
                        self::assertIsInt(
                            \file_put_contents(
                                $receipt . '/unexpected.txt',
                                'preserve this entry',
                            ),
                        );
                    }
                }

                $before = self::recoveryTree($recovery);

                self::assertRecoveryStorageFailure(
                    static fn () => $store->inspectRecoveryStorage($root),
                );

                self::assertSame(
                    $before,
                    self::recoveryTree($recovery),
                    $case,
                );

                self::assertRecoveryStorageFailure(
                    static fn () => $store->discardRecoverySnapshot(
                        $root,
                        $receiptId,
                    ),
                );

                self::assertSame(
                    $before,
                    self::recoveryTree($recovery),
                    $case,
                );

                $store->pruneEmptyRecoveryParents($root);

                self::assertSame(
                    $before,
                    self::recoveryTree($recovery),
                    $case,
                );
            } finally {
                self::remove($root);
            }
        }
    }

    public function testDiscardPrunesOnlyEmptyOwnedParentsAndPreservesProjectLock(): void
    {
        $root = self::root();

        try {
            $lockPath = $root . '/var/locks/dependency-sync.lock';

            self::assertTrue(\mkdir(\dirname($lockPath), 0777, true));
            self::assertIsInt(
                \file_put_contents($lockPath, 'persistent-lock-anchor'),
            );

            new ScopedFileLock()->exclusiveNonBlocking(
                $lockPath,
                static function () use ($root, $lockPath): void {
                    $store = new ComposerManifestStore();
                    $manifestBytes = "{\"require\":{}}\n";
                    $lockBytes = "{\"packages\":[]}\n";
                    $parent = $root . '/var/dependency-sync';
                    $recovery = $parent . '/recovery';

                    self::assertFileExists($lockPath);

                    self::assertIsInt(
                        \file_put_contents($root . '/var/unrelated.txt', 'var-owned'),
                    );

                    $store->writeRecoverySnapshot(
                        $root,
                        'z-retained',
                        $manifestBytes,
                        $lockBytes,
                    );
                    $store->writeRecoverySnapshot(
                        $root,
                        'a-current',
                        $manifestBytes,
                        null,
                    );

                    self::assertSame(
                        ['a-current', 'z-retained'],
                        $store->inspectRecoveryStorage($root),
                    );

                    $retained = self::recoveryTree($recovery . '/z-retained');

                    self::assertIsInt(
                        \file_put_contents($recovery . '/unrelated.txt', 'recovery-owned'),
                    );

                    $store->discardRecoverySnapshot($root, 'a-current');

                    self::assertDirectoryDoesNotExist($recovery . '/a-current');
                    self::assertSame(
                        $retained,
                        self::recoveryTree($recovery . '/z-retained'),
                    );
                    self::assertSame(
                        'recovery-owned',
                        \file_get_contents($recovery . '/unrelated.txt'),
                    );

                    self::assertTrue(\unlink($recovery . '/unrelated.txt'));

                    self::assertSame(
                        ['z-retained'],
                        $store->inspectRecoveryStorage($root),
                    );
                    self::assertSame(
                        $retained,
                        self::recoveryTree($recovery . '/z-retained'),
                    );

                    self::assertIsInt(
                        \file_put_contents($parent . '/unrelated.txt', 'parent-owned'),
                    );

                    $store->discardRecoverySnapshot($root, 'z-retained');

                    self::assertDirectoryDoesNotExist($recovery);
                    self::assertDirectoryExists($parent);
                    self::assertSame(
                        'parent-owned',
                        \file_get_contents($parent . '/unrelated.txt'),
                    );

                    $store->pruneEmptyRecoveryParents($root);

                    self::assertDirectoryExists($parent);

                    self::assertTrue(\unlink($parent . '/unrelated.txt'));

                    $store->pruneEmptyRecoveryParents($root);
                    $store->pruneEmptyRecoveryParents($root);

                    self::assertDirectoryDoesNotExist($recovery);
                    self::assertDirectoryDoesNotExist($parent);
                    self::assertNull($store->inspectRecoveryStorage($root));
                    self::assertDirectoryExists($root . '/var');
                    self::assertSame(
                        'var-owned',
                        \file_get_contents($root . '/var/unrelated.txt'),
                    );
                    self::assertFileExists($lockPath);
                },
            );

            self::assertFileExists($lockPath);
            self::assertSame(
                'persistent-lock-anchor',
                \file_get_contents($lockPath),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testRecoveryInspectionDiscardAndPruningNeverFollowSymlinks(): void
    {
        foreach (
            [
                'var',
                'dependency-sync',
                'recovery',
                'receipt',
                'snapshot',
            ] as $case
        ) {
            $root = self::root();

            try {
                $store = new ComposerManifestStore();
                $outside = $root . '/outside';

                self::assertTrue(\mkdir($outside));
                self::assertIsInt(
                    \file_put_contents(
                        $outside . '/composer.json.original',
                        "{\"require\":{}}\n",
                    ),
                );

                $recovery = $root . '/var/dependency-sync/recovery';
                $receipt = $recovery . '/z-unsafe';

                $outsideReceipt = match ($case) {
                    'var' => $outside . '/dependency-sync/recovery/z-unsafe',
                    'dependency-sync' => $outside . '/recovery/z-unsafe',
                    'recovery' => $outside . '/z-unsafe',
                    default => null,
                };

                if ($outsideReceipt !== null) {
                    self::assertTrue(\mkdir($outsideReceipt, 0777, true));
                    self::assertIsInt(
                        \file_put_contents(
                            $outsideReceipt . '/composer.json.original',
                            "{\"require\":{}}\n",
                        ),
                    );
                    self::assertIsInt(
                        \file_put_contents(
                            $outsideReceipt . '/composer.lock.original',
                            "{\"packages\":[]}\n",
                        ),
                    );
                }

                if ($case === 'receipt' || $case === 'snapshot') {
                    self::assertTrue(\mkdir($root . '/var'));

                    $store->writeRecoverySnapshot(
                        $root,
                        'a-valid',
                        "{\"require\":{}}\n",
                        null,
                    );
                }

                if ($case === 'snapshot') {
                    self::assertTrue(\mkdir($receipt));
                    self::assertIsInt(
                        \file_put_contents(
                            $receipt . '/composer.json.original',
                            "{\"require\":{}}\n",
                        ),
                    );
                }

                $path = match ($case) {
                    'var' => $root . '/var',
                    'dependency-sync' => $root . '/var/dependency-sync',
                    'recovery' => $recovery,
                    'receipt' => $receipt,
                    'snapshot' => $receipt . '/composer.lock.original',
                };

                $target = $case === 'snapshot'
                    ? $outside . '/composer.json.original'
                    : $outside;

                if (!\is_dir(\dirname($path))) {
                    self::assertTrue(\mkdir(\dirname($path), 0777, true));
                }

                self::assertTrue(
                    \function_exists('symlink'),
                    'Filesystem symlink support is required.',
                );
                self::assertTrue(
                    @\symlink($target, $path),
                    'Filesystem symlink creation failed: ' . $case,
                );

                \clearstatcache(true, $path);

                self::assertTrue(\is_link($path), $case);

                $before = self::recoveryTree($root);

                self::assertRecoveryStorageFailure(
                    static fn () => $store->inspectRecoveryStorage($root),
                );
                self::assertSame($before, self::recoveryTree($root), $case);

                self::assertRecoveryStorageFailure(
                    static fn () => $store->discardRecoverySnapshot(
                        $root,
                        'z-unsafe',
                    ),
                );
                self::assertSame($before, self::recoveryTree($root), $case);

                $store->pruneEmptyRecoveryParents($root);
                $store->pruneEmptyRecoveryParents($root);

                self::assertTrue(\is_link($path));
                self::assertSame($before, self::recoveryTree($root), $case);
            } finally {
                self::remove($root);
            }
        }
    }

    private static function assertRecoveryStorageFailure(callable $operation): void
    {
        try {
            $operation();

            self::fail('Expected recovery storage rejection.');
        } catch (DependencySyncException $exception) {
            self::assertSame(
                DependencySyncErrorCodes::RECOVERY_STORAGE_FAILED,
                $exception->errorCode(),
            );
        }
    }

    /** @return array<string, mixed> */
    private static function recoveryTree(string $path): array
    {
        $entries = \scandir($path);

        self::assertIsArray($entries);

        $result = [];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $child = $path . '/' . $entry;

            \clearstatcache(true, $child);

            if (\is_link($child)) {
                $target = \readlink($child);

                self::assertIsString($target);

                $result[$entry] = ['symlink', $target];

                continue;
            }

            if (\is_dir($child)) {
                $result[$entry] = ['directory', self::recoveryTree($child)];

                continue;
            }

            self::assertTrue(\is_file($child));

            $bytes = \file_get_contents($child);

            self::assertIsString($bytes);

            $result[$entry] = ['file', $bytes];
        }

        \ksort($result, \SORT_STRING);

        return $result;
    }

    private static function root(): string
    {
        $path = \sys_get_temp_dir()
            . '/coretsia-manifest-store-'
            . \bin2hex(\random_bytes(8));

        \mkdir($path, 0777, true);

        return $path;
    }

    private static function remove(string $path): void
    {
        if (\is_link($path)) {
            if (\DIRECTORY_SEPARATOR === '\\' && \is_dir($path)) {
                @\rmdir($path);
            } else {
                @\unlink($path);
            }

            return;
        }

        if (\is_file($path)) {
            @\unlink($path);
            return;
        }

        if (!\is_dir($path)) {
            return;
        }

        foreach (\scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                self::remove($path . '/' . $entry);
            }
        }

        @\rmdir($path);
    }
}
