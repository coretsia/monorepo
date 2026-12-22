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

namespace Coretsia\Tools\Tests\Integration;

use Coretsia\Tools\Tests\Contract\Support\ToolContractTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class DocumentationSplitPublicationTest extends ToolContractTestCase
{
    private const string PREFIX = 'packages/core/contracts';
    private const string FIXTURE_TOKEN = 'synthetic-fixture-token';
    private const string EXCLUDED_CONTENT = 'synthetic-excluded-documentation-content';

    private string $sandbox;
    private string $bash = 'bash';
    private int $commitOffset = 0;

    /** @var array<string, string> */
    private array $environment = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = $this->tempDir('coretsia-documentation-split');
        $this->ensureDir($this->sandbox . '/home');
        $this->ensureDir($this->sandbox . '/template');
        $this->writeBytesExact($this->sandbox . '/gitconfig', '');

        // Inherit only OS/process-discovery settings, not credential helpers,
        // Git overrides, SSH agents, or the caller's repository configuration.
        foreach (\getenv() as $key => $value) {
            if (\in_array(\strtoupper($key), [
                'PATH',
                'PATHEXT',
                'SYSTEMROOT',
                'WINDIR',
                'COMSPEC',
                'TEMP',
                'TMP',
                'TMPDIR',
                'OS',
                'MSYSTEM',
            ], true)) {
                $this->environment[$key] = $value;
            }
        }

        $this->environment += [
            'HOME' => $this->sandbox . '/home',
            'USERPROFILE' => $this->sandbox . '/home',
            'XDG_CONFIG_HOME' => $this->sandbox . '/home',
            'GIT_CONFIG_NOSYSTEM' => '1',
            'GIT_ATTR_NOSYSTEM' => '1',
            'GIT_CONFIG_GLOBAL' => $this->sandbox . '/gitconfig',
            'GIT_TEMPLATE_DIR' => $this->sandbox . '/template',
            'GIT_ALLOW_PROTOCOL' => 'file',
            'GIT_TERMINAL_PROMPT' => '0',
            'GIT_AUTHOR_NAME' => 'Coretsia Test',
            'GIT_AUTHOR_EMAIL' => 'fixture@example.invalid',
            'GIT_COMMITTER_NAME' => 'Coretsia Test',
            'GIT_COMMITTER_EMAIL' => 'fixture@example.invalid',
            'GIT_AUTHOR_DATE' => '@1700000000 +0000',
            'GIT_COMMITTER_DATE' => '@1700000000 +0000',
            'LC_ALL' => 'C',
            'CORETSIA_FIXTURE_PHP' => \str_replace('\\', '/', \PHP_BINARY),
        ];

        $git = $this->runCommand(['git', '--version'], $this->sandbox);
        $this->assertCommandPasses($git);
        self::assertStringStartsWith('git version ', $git['stdout']);

        if (\PHP_OS_FAMILY === 'Windows') {
            $execPath = \trim($this->git($this->sandbox, ['--exec-path']));
            $gitBash = \dirname(\str_replace('\\', '/', $execPath), 3) . '/bin/bash.exe';

            if (\is_file($gitBash)) {
                $this->bash = $gitBash;
            }
        }

        $bash = $this->runCommand(
            [$this->bash, '-c', 'git --version >/dev/null && command -v mktemp >/dev/null && command -v rm >/dev/null'],
            $this->sandbox,
        );
        $this->assertCommandPasses($bash);

        foreach (
            [
                'core.autocrlf' => 'false',
                'core.fileMode' => 'false',
                'core.symlinks' => 'false',
                'commit.gpgSign' => 'false',
                'tag.gpgSign' => 'false',
            ] as $key => $value
        ) {
            $this->git($this->sandbox, ['config', '--global', $key, $value]);
        }
    }

    protected function tearDown(): void
    {
        // Git object files can be read-only on Windows. The shared tooling
        // fixture cleanup owns deletion; make those files removable first.
        if (isset($this->sandbox) && \PHP_OS_FAMILY === 'Windows' && \is_dir($this->sandbox)) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->sandbox, \FilesystemIterator::SKIP_DOTS),
            );

            foreach ($iterator as $entry) {
                if ($entry->isFile() && !$entry->isLink()) {
                    @\chmod($entry->getPathname(), 0666);
                }
            }
        }

        parent::tearDown();

        if (isset($this->sandbox)) {
            self::assertDirectoryDoesNotExist($this->sandbox);
        }
    }

    public function testProjectionContainsOnlyAllowedCommittedBytesAndStartsAtActivation(): void
    {
        [$source, $before, $activation] = $this->createHistory();
        $unactivated = $this->splitResult($source, $before);
        $this->assertSplitFailure($unactivated, 'documentation split is not activated');

        $expected = $this->initialProjection();
        $split = $this->split($source, $activation);

        $this->assertSnapshot($source, $split, $expected);
        self::assertSame([$split], $this->lines($this->git($source, ['rev-list', $split])));
        self::assertStringContainsString(
            'Source-Commit: ' . $activation,
            $this->git($source, ['show', '-s', '--format=%B', $split]),
        );
        self::assertSame(
            [
                'coretsia-split-publisher[bot]',
                'actions@users.noreply.github.com',
                'coretsia-split-publisher[bot]',
                'actions@users.noreply.github.com',
            ],
            $this->lines($this->git($source, ['show', '-s', '--format=%an%n%ae%n%cn%n%ce', $split])),
        );
        self::assertSame(
            \trim($this->git($source, ['show', '-s', '--format=%ct', $activation])),
            \trim($this->git($source, ['show', '-s', '--format=%ct', $split])),
        );

        // Both a tracked edit and an untracked allowed document must be ignored.
        $this->write($source, 'docs/README.md', "# Uncommitted content\n");
        $this->write($source, 'docs/guides/untracked.md', self::EXCLUDED_CONTENT);
        $status = $this->git($source, ['status', '--porcelain=v1']);
        $index = $this->git($source, ['ls-files', '--stage']);
        $refs = $this->git($source, ['show-ref']);

        self::assertSame($split, $this->split($source, $activation));
        self::assertSame($status, $this->git($source, ['status', '--porcelain=v1']));
        self::assertSame($index, $this->git($source, ['ls-files', '--stage']));
        self::assertSame($refs, $this->git($source, ['show-ref']));
        self::assertSame($activation, \trim($this->git($source, ['rev-parse', 'HEAD'])));
    }

    public function testActivationFollowsMainFirstParentRatherThanFeatureBranchHistory(): void
    {
        [$source, $before, $featureActivation] = $this->createHistory();

        $this->git($source, ['checkout', '-b', 'documentation-feature', $featureActivation]);
        $this->write($source, 'docs/guides/guide.md', "# Reviewed guide\n");
        $this->commit($source, 'Revise feature documentation');

        $this->git($source, ['checkout', 'main']);
        $this->git($source, ['reset', '--hard', $before]);
        $this->write($source, 'tools/main.php', "<?php // Main branch change\n");
        $mainBeforeMerge = $this->commit($source, 'Main before integration');

        $this->git($source, ['merge', '--no-ff', '--no-edit', 'documentation-feature']);
        $merge = \trim($this->git($source, ['rev-parse', 'HEAD']));
        self::assertSame($mainBeforeMerge, \trim($this->git($source, ['rev-parse', $merge . '^1'])));

        $this->assertSplitFailure(
            $this->splitResult($source, $mainBeforeMerge),
            'documentation split is not activated',
        );
        $split = $this->split($source, $merge);

        $expected = $this->initialProjection();
        $expected['guides/guide.md'] = "# Reviewed guide\n";
        $this->assertSnapshot($source, $split, $expected);

        self::assertSame([$split], $this->lines($this->git($source, ['rev-list', $split])));
        self::assertStringContainsString(
            'Source-Commit: ' . $merge,
            $this->git($source, ['show', '-s', '--format=%B', $split]),
        );
    }

    public function testHistoryIsDeterministicAcrossIndependentClonesAndOnlyChangesWithProjection(): void
    {
        [$source, , $activation] = $this->createHistory();
        $first = $this->cloneRepository($source, 'first');
        $initial = $this->split($first, $activation);
        $expected = $this->initialProjection();

        $this->write($source, 'docs/guides/guide.md', "# Documentation changed\n");
        $docsOnly = $this->commit($source, 'Documentation only');
        $expected['guides/guide.md'] = "# Documentation changed\n";
        $secondProjection = $expected;

        $this->write($source, self::PREFIX . '/src/Example.php', "<?php // Package change\n");
        $packageOnly = $this->commit($source, 'Package only');

        $this->write($source, 'docs/assets/excluded.md', self::EXCLUDED_CONTENT . '-changed');
        $excludedOnly = $this->commit($source, 'Excluded only');

        $this->git($source, ['rm', 'docs/ops/operations.md']);
        $deletion = $this->commit($source, 'Delete a document');
        unset($expected['ops/operations.md']);
        $thirdProjection = $expected;

        $this->write($source, 'docs/ssot/contract.md', "# New contract\n");
        $this->write($source, self::PREFIX . '/src/Example.php', "<?php // Combined change\n");
        $combined = $this->commit($source, 'Code and documentation');
        $expected['ssot/contract.md'] = "# New contract\n";

        $second = $this->cloneRepository($source, 'second');
        $this->git($first, ['fetch', 'origin', 'main']);

        self::assertSame($initial, $this->split($first, $activation));
        self::assertSame($initial, $this->split($second, $activation));

        $changed = $this->split($second, $docsOnly);
        $deleted = $this->split($second, $deletion);
        $final = $this->split($second, $combined);

        self::assertNotSame($initial, $changed);
        self::assertNotSame($changed, $deleted);
        self::assertNotSame($deleted, $final);
        self::assertSame($changed, $this->split($second, $packageOnly));
        self::assertSame($changed, $this->split($second, $excludedOnly));
        self::assertSame($final, $this->split($first, $combined));
        self::assertSame($this->tree($first, $final), $this->tree($second, $final));

        self::assertSame(
            [$final, $deleted, $changed, $initial],
            $this->lines($this->git($second, ['rev-list', $final])),
        );

        foreach (
            [
                $initial => $this->initialProjection(),
                $changed => $secondProjection,
                $deleted => $thirdProjection,
                $final => $expected,
            ] as $revision => $projection
        ) {
            $this->assertSnapshot($second, $revision, $projection);
        }

        self::assertSame($activation, \trim($this->git($first, ['rev-parse', 'HEAD'])));
        self::assertSame($combined, \trim($this->git($second, ['rev-parse', 'HEAD'])));
    }

    #[DataProvider('requiredRoots')]
    public function testMissingRequiredRootFailsAtSelectedSourceAndCanBeCorrected(
        string $sourcePath,
        string $publishedPath,
    ): void {
        [$source, , $activation] = $this->createHistory();
        $initial = $this->split($source, $activation);
        $expected = $this->initialProjection();

        $this->git($source, ['rm', $sourcePath]);
        $missing = $this->commit($source, 'Missing root');

        $this->assertSplitFailure(
            $this->splitResult($source, $missing),
            'missing required root file: ' . $publishedPath,
        );

        $this->write($source, $sourcePath, $expected[$publishedPath]);
        $corrected = $this->commit($source, 'Restore required root');
        $split = $this->split($source, $corrected);

        // A historical deletion is represented faithfully; it cannot block a
        // corrected source that now has every mandatory publication root.
        $history = $this->lines($this->git($source, ['rev-list', $split]));
        self::assertCount(3, $history);
        self::assertSame($initial, $history[2]);
        $historical = $expected;
        unset($historical[$publishedPath]);

        $this->assertSnapshot($source, $history[0], $expected);
        $this->assertSnapshot($source, $history[1], $historical);
        $this->assertSnapshot($source, $history[2], $expected);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function requiredRoots(): iterable
    {
        yield 'documentation README' => ['docs/README.md', 'README.md'];
        yield 'license' => ['LICENSE', 'LICENSE'];
        yield 'notice' => ['NOTICE', 'NOTICE'];
        yield 'security' => ['SECURITY.md', 'SECURITY.md'];
    }

    #[DataProvider('unsupportedEntries')]
    public function testUnsupportedSelectedEntryFailsButIsNotCopiedFromHistory(string $path, string $mode): void
    {
        [$source, , $activation] = $this->createHistory();
        $initial = $this->split($source, $activation);

        // Manipulate committed modes through Git's index, not OS chmod or
        // symlink privileges. This also exercises Git modes on Windows.
        $sentinel = $this->sandbox . '/excluded-content';
        $this->writeBytesExact($sentinel, self::EXCLUDED_CONTENT);
        $object = $mode === '160000'
            ? $activation
            : \trim($this->git($source, ['hash-object', '-w', $sentinel]));

        $this->git($source, ['update-index', '--add', '--cacheinfo', "{$mode},{$object},{$path}"]);
        $invalid = $this->commit($source, 'Unsupported documentation entry', stageAll: false);
        $this->assertSplitFailure(
            $this->splitResult($source, $invalid),
            'unsupported documentation path, file type or mode',
        );

        $this->git($source, ['update-index', '--force-remove', '--', $path]);
        $corrected = $this->commit($source, 'Remove unsupported entry', stageAll: false);
        $recovered = $this->split($source, $corrected);

        self::assertSame($initial, $recovered);
        self::assertSame([$initial], $this->lines($this->git($source, ['rev-list', $recovered])));
        $this->assertSnapshot($source, $recovered, $this->initialProjection());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unsupportedEntries(): iterable
    {
        yield 'non-markdown' => ['docs/guides/excluded.txt', '100644'];
        yield 'executable Markdown' => ['docs/guides/executable.md', '100755'];
        yield 'symlink' => ['docs/guides/symlink.md', '120000'];
        yield 'gitlink' => ['docs/guides/submodule', '160000'];
    }

    public function testExistingWorkflowMatrixAndSharedPublicationStepsPublishDocumentationAndImmutableTags(): void
    {
        [$source, , $activation] = $this->createHistory();
        $matrix = $this->buildMatrix();
        $this->assertWorkflowWiring();

        $docs = $matrix[2];
        $remote = $this->createBareRemote('docs');
        $initial = $this->split($source, $activation);

        $this->publishMain($source, $docs, 'main-initial', $initial);
        self::assertSame(['refs/heads/main'], $this->remoteRefs($remote));
        self::assertSame($initial, $this->remoteRevision($remote, 'refs/heads/main'));

        $this->write($source, 'docs/guides/guide.md', "# Updated documentation\n");
        $docsOnly = $this->commit($source, 'Documentation only');
        self::assertSame(
            ['docs/guides/guide.md'],
            $this->lines($this->git($source, ['diff-tree', '--no-commit-id', '--name-only', '-r', $docsOnly])),
        );
        $updated = $this->split($source, $docsOnly);

        $this->publishMain($source, $docs, 'main-updated', $updated);
        self::assertSame(['refs/heads/main'], $this->remoteRefs($remote));
        self::assertSame($updated, $this->remoteRevision($remote, 'refs/heads/main'));
        self::assertNotSame($initial, $updated);
        self::assertSame($initial, \trim($this->git($source, ['rev-parse', $updated . '^'])));

        // Attempting to move main backwards through a non-force push fails.
        $stale = $this->runCommand(['git', 'push', $remote, $initial . ':refs/heads/main'], $source);
        self::assertNotSame(0, $stale['exit']);
        self::assertSame($updated, $this->remoteRevision($remote, 'refs/heads/main'));

        // A release may publish a new documentation projection directly;
        // it must advance main before creating its annotated release tag.
        $this->write($source, 'docs/ssot/contract.md', "# Released contract\n");
        $this->write($source, self::PREFIX . '/src/Example.php', "<?php // Production release\n");
        $releaseSource = $this->commit($source, 'Code and documentation release');
        $releaseSplit = $this->split($source, $releaseSource);
        self::assertNotSame($updated, $releaseSplit);
        self::assertSame($updated, \trim($this->git($source, ['rev-parse', $releaseSplit . '^'])));

        $this->git($source, ['tag', 'v0.17.0', $releaseSource]);
        $release = $this->checkoutRelease($source, 'release-first', 'v0.17.0', $releaseSource);
        $environment = $this->createSplitBranch($release, $docs, $releaseSplit);
        $environment['GITHUB_REF_NAME'] = 'v0.17.0';

        $this->assertCommandPasses(
            $this->runWorkflowStep('Push split release tag on monorepo tag push', $release, $environment),
        );
        self::assertSame($releaseSplit, $this->remoteRevision($remote, 'refs/heads/main'));
        self::assertSame($releaseSplit, $this->remoteRevision($remote, 'refs/tags/v0.17.0^{}'));
        self::assertSame('tag', \trim($this->git($remote, ['cat-file', '-t', 'refs/tags/v0.17.0'])));
        $originalTag = $this->remoteRevision($remote, 'refs/tags/v0.17.0');

        $duplicate = $this->runWorkflowStep('Push split release tag on monorepo tag push', $release, $environment);
        self::assertSame(1, $duplicate['exit']);
        self::assertStringContainsString('Refusing to overwrite immutable release tag.', $duplicate['stderr']);
        self::assertSame($originalTag, $this->remoteRevision($remote, 'refs/tags/v0.17.0'));

        $this->write($source, self::PREFIX . '/src/Example.php', "<?php // Release without a docs change\n");
        $nextRelease = $this->commit($source, 'Production release without documentation change');
        $this->git($source, ['tag', 'v0.17.1', $nextRelease]);
        self::assertSame($releaseSplit, $this->split($source, $nextRelease));

        $release = $this->checkoutRelease($source, 'release-second', 'v0.17.1', $nextRelease);
        $environment = $this->createSplitBranch($release, $docs, $releaseSplit);
        $environment['GITHUB_REF_NAME'] = 'v0.17.1';

        $this->assertCommandPasses(
            $this->runWorkflowStep('Push split release tag on monorepo tag push', $release, $environment),
        );
        self::assertSame($releaseSplit, $this->remoteRevision($remote, 'refs/tags/v0.17.1^{}'));
        self::assertSame($releaseSplit, $this->remoteRevision($remote, 'refs/heads/main'));

        // Exercise the real immutability guard with a different projected tree.
        $this->write($source, 'docs/README.md', "# Different documentation\n");
        $later = $this->commit($source, 'Documentation after release');
        $different = $this->split($source, $later);
        self::assertNotSame($releaseSplit, $different);

        $replay = $this->cloneRepository($source, 'immutability');
        $environment = $this->createSplitBranch($replay, $docs, $different);
        $environment['GITHUB_REF_NAME'] = 'v0.17.0';
        $duplicate = $this->runWorkflowStep('Push split release tag on monorepo tag push', $replay, $environment);

        self::assertSame(1, $duplicate['exit']);
        self::assertStringContainsString('Refusing to overwrite immutable release tag.', $duplicate['stderr']);
        self::assertSame($originalTag, $this->remoteRevision($remote, 'refs/tags/v0.17.0'));
        self::assertSame($releaseSplit, $this->remoteRevision($remote, 'refs/heads/main'));
        self::assertSame(
            ['refs/heads/main', 'refs/tags/v0.17.0', 'refs/tags/v0.17.1'],
            $this->remoteRefs($remote),
        );
    }

    public function testPackageBranchRetainsExistingSubtreeSplitAndSharedPublication(): void
    {
        [$source, , $activation] = $this->createHistory();
        $matrix = $this->buildMatrix();
        $this->assertWorkflowWiring();
        $package = $matrix[0];
        $remote = $this->createBareRemote('core-contracts');

        $baseline = $this->cloneRepository($source, 'package-baseline');
        $expected = \trim($this->git($baseline, ['subtree', 'split', '--prefix=' . self::PREFIX, $activation]));

        $runner = $this->cloneRepository($source, 'package-runner');
        $identity = $this->runWorkflowStep('Validate package composer identity', $runner, [
            'PREFIX' => self::PREFIX,
            'COMPOSER_NAME' => 'coretsia/core-contracts',
        ]);
        $this->assertCommandPasses($identity);

        $environment = $this->createSplitBranch($runner, $package, $expected);
        $this->assertCommandPasses(
            $this->runWorkflowStep('Push split main on monorepo main push', $runner, $environment),
        );
        self::assertSame($expected, $this->remoteRevision($remote, 'refs/heads/main'));
        self::assertSame(
            ['composer.json', 'src/Example.php'],
            $this->lines($this->git($remote, ['ls-tree', '-r', '--name-only', $expected])),
        );
        self::assertSame($this->tree($baseline, $expected), $this->tree($remote, $expected));
        self::assertSame(['refs/heads/main'], $this->remoteRefs($remote));

        $environment['GITHUB_REF_NAME'] = 'v0.17.0';
        $this->assertCommandPasses(
            $this->runWorkflowStep('Push split release tag on monorepo tag push', $runner, $environment),
        );
        self::assertSame($expected, $this->remoteRevision($remote, 'refs/tags/v0.17.0^{}'));
    }

    /**
     * @return array{string, string, string}
     */
    private function createHistory(): array
    {
        $source = $this->sandbox . '/source';
        $this->ensureDir($source);
        $this->git($source, ['init', '--initial-branch=main', '--object-format=sha1']);

        $this->write($source, 'docs/guides/pre-activation.md', self::EXCLUDED_CONTENT);
        $this->write($source, self::PREFIX . '/composer.json', "{\"name\":\"coretsia/core-contracts\"}\n");
        $this->write($source, self::PREFIX . '/src/Example.php', "<?php // Fixture\n");
        $before = $this->commit($source, 'Before documentation publication');

        $this->git($source, ['rm', 'docs/guides/pre-activation.md']);

        foreach ($this->initialProjection() as $path => $bytes) {
            $sourcePath = \in_array($path, ['LICENSE', 'NOTICE', 'SECURITY.md'], true)
                ? $path
                : 'docs/' . $path;
            $this->write($source, $sourcePath, $bytes);
        }

        foreach (
            [
                'docs/assets/excluded.md',
                'docs/roadmap/roadmap.md',
                'docs/private/internal.md',
                'docs/unrelated.md',
                'README.md',
                'composer.json',
                'tools/internal.php',
                '.github/private.md',
            ] as $path
        ) {
            $this->write($source, $path, self::EXCLUDED_CONTENT);
        }

        $this->write(
            $source,
            '.github/scripts/split-docs.sh',
            $this->readBytes($this->repoRoot() . '/.github/scripts/split-docs.sh'),
        );

        return [$source, $before, $this->commit($source, 'Activate documentation publication')];
    }

    /**
     * @return array<string, string>
     */
    private function initialProjection(): array
    {
        return [
            'LICENSE' => "Synthetic license\r\nPreserve exact bytes.\r\n",
            'NOTICE' => "Synthetic notice\nPreserve exact bytes.\n",
            'README.md' => "# Documentation\n",
            'SECURITY.md' => "# Security\n",
            'adr/ADR-0001-example.md' => "# ADR\n",
            'architecture/architecture.md' => "# Architecture\n",
            'guides/guide.md' => "# Guide\n",
            'guides/nested/example.md' => "# Nested guide\n",
            'ops/operations.md' => "# Operations\n",
            'ssot/contract.md' => "# Contract\n",
        ];
    }

    /**
     * @param array<string, string> $expected
     */
    private function assertSnapshot(string $repository, string $commit, array $expected): void
    {
        \ksort($expected, \SORT_STRING);

        self::assertSame(
            \array_keys($expected),
            $this->lines($this->git($repository, ['ls-tree', '-r', '--name-only', $commit])),
        );

        foreach ($expected as $path => $bytes) {
            self::assertSame($bytes, $this->git($repository, ['cat-file', 'blob', $commit . ':' . $path]));
        }

        foreach ($this->lines($this->git($repository, ['ls-tree', '-r', $commit])) as $entry) {
            self::assertStringStartsWith('100644 blob ', $entry);
        }
    }

    private function commit(string $source, string $message, bool $stageAll = true): string
    {
        if ($stageAll) {
            $this->git($source, ['add', '-A']);
        }

        $timestamp = '@' . (string) (1700000000 + ++$this->commitOffset) . ' +0000';
        $result = $this->runCommand(['git', 'commit', '-m', $message], $source, [
            'GIT_AUTHOR_DATE' => $timestamp,
            'GIT_COMMITTER_DATE' => $timestamp,
        ]);
        $this->assertCommandPasses($result);

        return \trim($this->git($source, ['rev-parse', 'HEAD']));
    }

    private function cloneRepository(string $source, string $name): string
    {
        $clone = $this->sandbox . '/' . $name;
        $this->git($this->sandbox, ['clone', '--no-local', '--no-tags', $source, $clone]);

        return $clone;
    }

    private function checkoutRelease(string $source, string $name, string $tag, string $expected): string
    {
        $clone = $this->cloneRepository($source, $name);
        $this->git($clone, ['fetch', 'origin', 'refs/tags/' . $tag . ':refs/tags/' . $tag]);
        $this->git($clone, ['checkout', '--detach', 'refs/tags/' . $tag]);

        self::assertSame($expected, \trim($this->git($clone, ['rev-parse', 'HEAD'])));

        return $clone;
    }

    private function split(string $source, string $commit): string
    {
        $result = $this->splitResult($source, $commit);
        $this->assertCommandPasses($result);
        self::assertSame('', $result['stderr']);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{40}\r?\n\z/', $result['stdout']);

        return \trim($result['stdout']);
    }

    /**
     * @return array{exit:int,stdout:string,stderr:string}
     */
    private function splitResult(string $source, string $commit): array
    {
        return $this->runCommand([$this->bash, '.github/scripts/split-docs.sh', $commit], $source);
    }

    /**
     * @param array{exit:int,stdout:string,stderr:string} $result
     */
    private function assertSplitFailure(array $result, string $reason): void
    {
        self::assertSame(1, $result['exit']);
        self::assertSame('', $result['stdout']);
        self::assertStringContainsString('split-docs: ' . $reason, $result['stderr']);
    }

    private function tree(string $repository, string $commit): string
    {
        return \trim($this->git($repository, ['rev-parse', $commit . '^{tree}']));
    }

    /**
     * @return list<array<string, string>>
     */
    private function buildMatrix(): array
    {
        $source = $this->sandbox . '/matrix-fixture';
        $this->ensureDir($source . '/.github');

        // Feed the real workflow block synthetic package-only split-plan
        // evidence. No real package installation or second matrix builder.
        $this->writeJson($source . '/.github/split-publish-packages.json', [
            'schemaVersion' => 'coretsia.splitPublishPackages.v1',
            'packages' => [
                ['package_id' => 'core/kernel'],
                ['package_id' => 'core/contracts'],
            ],
        ]);
        $this->ensureDir($source . '/ci');
        $this->writeJson($source . '/ci/split-plan.json', [
            'schemaVersion' => 'coretsia.splitPlan.v1',
            'packages' => [
                [
                    'package_id' => 'core/contracts',
                    'pathPrefix' => self::PREFIX . '/',
                    'splitRepo' => 'coretsia/core-contracts',
                    'composerName' => 'coretsia/core-contracts',
                ],
                [
                    'package_id' => 'core/kernel',
                    'pathPrefix' => 'packages/core/kernel/',
                    'splitRepo' => 'coretsia/core-kernel',
                    'composerName' => 'coretsia/core-kernel',
                ],
                [
                    'package_id' => 'core/not-allowlisted',
                    'pathPrefix' => 'packages/core/not-allowlisted/',
                    'splitRepo' => 'coretsia/not-allowlisted',
                    'composerName' => 'coretsia/not-allowlisted',
                ],
            ],
        ]);

        $output = $this->sandbox . '/matrix-output';
        $this->writeBytesExact($output, '');
        $this->assertCommandPasses($this->runWorkflowStep('Build publish matrix from allowlist', $source, [
            'GITHUB_OUTPUT' => $output,
        ]));

        $line = \trim($this->readBytes($output));
        self::assertStringStartsWith('matrix=', $line);
        $matrix = \json_decode(\substr($line, 7), true, 512, \JSON_THROW_ON_ERROR);

        $expected = [
            [
                'kind' => 'package',
                'package_id' => 'core/contracts',
                'prefix' => self::PREFIX,
                'split_repo' => 'coretsia/core-contracts',
                'split_owner' => 'coretsia',
                'split_repo_name' => 'core-contracts',
                'composer_name' => 'coretsia/core-contracts',
            ],
            [
                'kind' => 'package',
                'package_id' => 'core/kernel',
                'prefix' => 'packages/core/kernel',
                'split_repo' => 'coretsia/core-kernel',
                'split_owner' => 'coretsia',
                'split_repo_name' => 'core-kernel',
                'composer_name' => 'coretsia/core-kernel',
            ],
            [
                'kind' => 'docs',
                'target_id' => 'docs',
                'split_repo' => 'coretsia/docs',
                'split_owner' => 'coretsia',
                'split_repo_name' => 'docs',
            ],
        ];

        self::assertSame(['include' => $expected], $matrix);

        return $matrix['include'];
    }

    private function assertWorkflowWiring(): void
    {
        $workflow = $this->workflow();

        self::assertSame(
            1,
            \preg_match('/^on:\n(.*?)(?=^[A-Za-z_-][A-Za-z0-9_-]*:|\z)/ms', $workflow, $trigger),
        );
        self::assertSame(
            "  push:\n    branches:\n      - main\n    tags:\n      - \"v*\"",
            \rtrim($trigger[1]),
        );

        self::assertStringContainsString(
            'name: "split publish / ${{ matrix.target_id || matrix.package_id }}"',
            $workflow,
        );
        self::assertStringContainsString('matrix: ${{ fromJSON(needs.prepare.outputs.matrix) }}', $workflow);
        self::assertStringContainsString('fail-fast: false', $workflow);

        $publishStart = \strpos($workflow, "\n  publish:\n");
        self::assertNotFalse($publishStart);
        $publish = \substr($workflow, $publishStart);

        self::assertStringContainsString("    needs:\n      - prepare\n", $publish);
        self::assertStringNotContainsString("\n    if:", $publish);

        $offset = 0;
        foreach (
            [
                'Validate package composer identity',
                'Create split branch',
                'Create GitHub App token for split repository',
                'Verify split repository token access',
                'Push split main on monorepo main push',
                'Push split release tag on monorepo tag push',
            ] as $name
        ) {
            $position = \strpos($publish, '      - name: "' . $name . '"', $offset);
            self::assertNotFalse($position);
            $offset = $position + 1;
        }

        $identity = $this->workflowStep('Validate package composer identity');
        self::assertStringContainsString('if: ${{ matrix.kind == \'package\' }}', $identity);

        $split = $this->workflowStep('Create split branch');
        self::assertStringContainsString('SPLIT_KIND: ${{ matrix.kind }}', $split);
        self::assertStringNotContainsString('        if:', $split);

        $token = $this->workflowStep('Create GitHub App token for split repository');
        self::assertStringContainsString('owner: ${{ matrix.split_owner }}', $token);
        self::assertStringContainsString('repositories: ${{ matrix.split_repo_name }}', $token);
        self::assertStringNotContainsString('        if:', $token);

        $access = $this->workflowStep('Verify split repository token access');
        self::assertStringContainsString('SPLIT_TOKEN: ${{ steps.split-token.outputs.token }}', $access);
        self::assertStringNotContainsString('        if:', $access);

        foreach (
            [
                'Push split main on monorepo main push' => "github.ref_type == 'branch' && github.ref_name == 'main'",
                'Push split release tag on monorepo tag push' => "github.ref_type == 'tag'",
            ] as $name => $condition
        ) {
            $step = $this->workflowStep($name);
            self::assertStringContainsString('if: ${{ ' . $condition . ' }}', $step);
            self::assertStringContainsString('SPLIT_TOKEN: ${{ steps.split-token.outputs.token }}', $step);
        }
    }

    /**
     * @param array<string, string> $target
     */
    private function publishMain(string $source, array $target, string $name, string $expected): void
    {
        $runner = $this->cloneRepository($source, $name);
        $environment = $this->createSplitBranch($runner, $target, $expected);
        $this->assertCommandPasses(
            $this->runWorkflowStep('Push split main on monorepo main push', $runner, $environment),
        );
    }

    /**
     * @param array<string, string> $target
     * @return array<string, string>
     */
    private function createSplitBranch(string $source, array $target, string $expected): array
    {
        $sha = \trim($this->git($source, ['rev-parse', 'HEAD']));
        $output = $this->sandbox . '/github-env';
        $this->writeBytesExact($output, '');

        $environment = [
            'SPLIT_KIND' => $target['kind'],
            'SPLIT_REPO' => $target['split_repo'],
            'SPLIT_REPO_NAME' => $target['split_repo_name'],
            'PREFIX' => $target['prefix'] ?? '',
            'GITHUB_SHA' => $sha,
            'GITHUB_ENV' => $output,
            'SPLIT_TOKEN' => self::FIXTURE_TOKEN,
        ];

        $this->assertCommandPasses($this->runWorkflowStep('Create split branch', $source, $environment));

        $branch = 'split-' . $target['split_repo_name'] . '-' . $sha;
        self::assertSame('SPLIT_BRANCH=' . $branch, \trim($this->readBytes($output)));
        self::assertSame($expected, \trim($this->git($source, ['rev-parse', $branch])));
        $environment['SPLIT_BRANCH'] = $branch;

        return $environment;
    }

    private function createBareRemote(string $name): string
    {
        $remote = $this->sandbox . '/' . $name . '.git';
        $this->git($this->sandbox, ['init', '--bare', '--initial-branch=main', '--object-format=sha1', $remote]);

        // Run the exact push steps. Git rewrites the synthetic workflow URL to
        // a local bare repository, and GIT_ALLOW_PROTOCOL=file prohibits network.
        $url = 'https://x-access-token:' . self::FIXTURE_TOKEN . '@github.com/coretsia/' . $name . '.git';
        $localUrl = (\PHP_OS_FAMILY === 'Windows' ? 'file:///' : 'file://') . $remote;
        $this->git($this->sandbox, ['config', '--global', '--add', 'url.' . $localUrl . '.insteadOf', $url]);

        return $remote;
    }

    /**
     * @return list<string>
     */
    private function remoteRefs(string $remote): array
    {
        return $this->lines($this->git($remote, ['for-each-ref', '--sort=refname', '--format=%(refname)']));
    }

    private function remoteRevision(string $remote, string $ref): string
    {
        return \trim($this->git($remote, ['rev-parse', $ref]));
    }

    private function workflow(): string
    {
        return \str_replace(
            ["\r\n", "\r"],
            "\n",
            $this->readBytes($this->repoRoot() . '/.github/workflows/split-publish.yml')
        );
    }

    private function workflowStep(string $name): string
    {
        // Extract the existing named step without bringing in a YAML parser
        // or implementing a second publication workflow in the tests.
        $pattern = '/^ {6}- name: "' . \preg_quote($name, '/') . '"\n(.*?)(?=^ {6}- name:|^ {2}[a-zA-Z_-]+:|\z)/ms';
        self::assertSame(1, \preg_match_all($pattern, $this->workflow(), $matches));

        return $matches[1][0];
    }

    /**
     * @param array<string, string> $environment
     * @return array{exit:int,stdout:string,stderr:string}
     */
    private function runWorkflowStep(string $name, string $source, array $environment): array
    {
        $step = $this->workflowStep($name);
        self::assertSame(1, \preg_match('/^ {8}run: \|\n((?: {10}[^\n]*\n|\n)*)/m', $step, $match));
        $body = \preg_replace('/^ {10}/m', '', $match[1]);
        self::assertIsString($body);

        // The CI script calls php by name. Bind it to the current PHPUnit
        // interpreter, including PHP installations whose path has spaces.
        $script = 'php() { "$CORETSIA_FIXTURE_PHP" "$@"; }' . "\n" . $body;

        return $this->runCommand([$this->bash, '-c', $script], $source, $environment);
    }

    private function write(string $repository, string $path, string $bytes): void
    {
        $this->ensureDir(\dirname($repository . '/' . $path));
        $this->writeBytesExact($repository . '/' . $path, $bytes);
    }

    /**
     * @return list<string>
     */
    private function lines(string $output): array
    {
        $output = \trim(\str_replace(["\r\n", "\r"], "\n", $output));

        return $output === '' ? [] : \explode("\n", $output);
    }

    /**
     * @param list<string> $arguments
     */
    private function git(string $cwd, array $arguments): string
    {
        $result = $this->runCommand(['git', ...$arguments], $cwd);
        $this->assertCommandPasses($result);

        return $result['stdout'];
    }

    /**
     * @param array{exit:int,stdout:string,stderr:string} $result
     */
    private function assertCommandPasses(array $result): void
    {
        self::assertSame(0, $result['exit'], $result['stdout'] . "\n" . $result['stderr']);
    }

    /**
     * @param list<string> $command
     * @param array<string, string> $environment
     * @return array{exit:int,stdout:string,stderr:string}
     */
    private function runCommand(array $command, string $cwd, array $environment = []): array
    {
        // File-backed output avoids pipe-buffer deadlocks during subtree,
        // clone, and push operations on both supported operating systems.
        $stdout = \tmpfile();
        $stderr = \tmpfile();
        self::assertIsResource($stdout);
        self::assertIsResource($stderr);

        try {
            $process = @\proc_open(
                $command,
                [0 => ['pipe', 'r'], 1 => $stdout, 2 => $stderr],
                $pipes,
                $cwd,
                \array_replace($this->environment, $environment),
                ['bypass_shell' => true],
            );

            if (!\is_resource($process)) {
                return ['exit' => 1, 'stdout' => '', 'stderr' => 'process-unavailable'];
            }

            \fclose($pipes[0]);
            $exit = \proc_close($process);
            \rewind($stdout);
            \rewind($stderr);
            $output = \stream_get_contents($stdout);
            $errors = \stream_get_contents($stderr);
            self::assertIsString($output);
            self::assertIsString($errors);

            return ['exit' => $exit, 'stdout' => $output, 'stderr' => $errors];
        } finally {
            \fclose($stdout);
            \fclose($stderr);
        }
    }
}
