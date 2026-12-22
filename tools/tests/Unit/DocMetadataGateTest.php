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

use Coretsia\Tools\Support\RepositoryContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DocMetadataGateTest extends TestCase
{
    private ?string $temporaryRoot = null;

    protected function tearDown(): void
    {
        try {
            if ($this->temporaryRoot !== null) {
                $this->removeTree($this->temporaryRoot);
                @\rmdir(\dirname($this->temporaryRoot));
            }
        } finally {
            parent::tearDown();
        }
    }

    /**
     * @param list<string> $diagnostics
     */
    #[DataProvider('fixtureCases')]
    public function testFixtureContract(string $fixture, array $diagnostics): void
    {
        $root = $this->fixtureRoot($fixture);

        if ($fixture === 'MarkdownNamedDirectory') {
            self::assertDirectoryExists($root . '/docs/ssot/a bad.md');
            self::assertFileExists($root . '/docs/ssot/a bad.md/.gitkeep');
        }

        $result = $this->runGate(['--path=' . $root]);
        if ($diagnostics === []) {
            $this->assertPass($result);
        } else {
            $this->assertViolation($result, $diagnostics);
        }
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function fixtureCases(): iterable
    {
        yield 'pass' => ['Pass', []];
        yield 'duplicate registration' => [
            'DuplicateRegistration',
            ['docs/ssot/example.md: document-registered-multiple-times'],
        ];
        yield 'malformed duplicate' => [
            'MalformedDuplicate',
            ['docs/ssot/INDEX.md: index-entry-format-invalid:line-20'],
        ];
        yield 'empty index' => [
            'EmptyIndex',
            [
                'docs/ssot/INDEX.md: index-empty',
                'docs/ssot/example.md: document-not-registered',
            ],
        ];
        yield 'invalid index entry' => [
            'InvalidIndexEntry',
            ['docs/ssot/INDEX.md: index-entry-format-invalid:line-21'],
        ];
        yield 'missing document' => [
            'MissingDocument',
            ['docs/ssot/missing.md: document-missing'],
        ];
        yield 'missing metadata' => [
            'MissingMetadataBlock',
            ['docs/ssot/example.md: metadata-block-missing'],
        ];
        yield 'markdown-named directory' => ['MarkdownNamedDirectory', []];
        yield 'unregistered documents' => [
            'UnregisteredDocuments',
            [
                'docs/adr/ADR-0002-unregistered.md: document-not-registered',
                'docs/ssot/unregistered.md: document-not-registered',
            ],
        ];
        yield 'unsorted index' => [
            'UnsortedIndex',
            ['docs/ssot/INDEX.md: index-entry-order-invalid:line-20'],
        ];
        yield 'sorted diagnostics' => [
            'SortedDiagnostics',
            [
                'docs/adr/ADR-0001-a.md: owner-mismatch',
                'docs/ssot/INDEX.md: index-entry-order-invalid:line-20',
                'docs/ssot/a.md: owner-mismatch',
                'docs/ssot/b.md: owner-mismatch',
            ],
        ];
    }

    #[DataProvider('adrStatuses')]
    public function testCanonicalAdrStatusPasses(string $status): void
    {
        $root = $this->copyPassFixture();
        $this->setDocument($root, 'docs/adr/ADR-0001-example.md', $this->adrDocument($status));

        if ($status === 'superseded') {
            $this->addAdr($root, 'ADR-0002-replacement.md', 'accepted');
            $this->append(
                $root . '/docs/adr/ADR-0001-example.md',
                "\n## Superseded by\n\n- [ADR-0002](./ADR-0002-replacement.md)\n",
            );
        }

        $this->assertPass($this->runGate(['--path=' . $root]));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function adrStatuses(): iterable
    {
        foreach (['proposed', 'accepted', 'superseded', 'rejected', 'deprecated'] as $status) {
            yield $status => [$status];
        }
    }

    #[DataProvider('invalidMetadataCases')]
    public function testInvalidMetadataFailsWithoutEchoingValues(
        string $path,
        string $document,
        string $reason,
    ): void {
        $root = $this->copyPassFixture();
        $this->setDocument($root, $path, $document);

        $this->assertViolation(
            $this->runGate(['--path=' . $root]),
            [$path . ': ' . $reason],
        );
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalidMetadataCases(): iterable
    {
        $ssot = 'docs/ssot/example.md';
        $adr = 'docs/adr/ADR-0001-example.md';

        $ssotCases = [
            'legacy ssotVersion' => ["ssotVersion: 1\nowner: repo", 'metadata-keys-invalid'],
            'SSoT status' => ["status: accepted\nowner: repo", 'metadata-keys-invalid'],
            'unknown key' => ["owner: repo\nextra: value", 'metadata-keys-invalid'],
            'duplicate owner' => ["owner: repo\nowner: repo", 'metadata-key-duplicate'],
            'missing owner' => ['other: repo', 'metadata-keys-invalid'],
            'empty owner' => ['owner: ', 'metadata-entry-invalid'],
            'invalid owner' => ['owner: SyntheticPrivateOwner', 'metadata-owner-invalid'],
            'owner traversal' => ['owner: core/../kernel', 'metadata-owner-invalid'],
            'owner list' => ['owner: [repo]', 'metadata-owner-invalid'],
            'owner map' => ['owner: {id:repo}', 'metadata-owner-invalid'],
            'owner quoted scalar' => ['owner: "repo"', 'metadata-owner-invalid'],
            'malformed entry' => ['owner = repo', 'metadata-entry-invalid'],
            'indented entry' => ['  owner: repo', 'metadata-entry-invalid'],
            'empty metadata' => ['', 'metadata-keys-invalid'],
        ];

        foreach ($ssotCases as $name => [$metadata, $reason]) {
            yield $name => [
                $ssot,
                "# Example SSoT\n\n```yaml\n" . ($metadata === '' ? '' : $metadata . "\n") . "```\n",
                $reason,
            ];
        }

        $adrCases = [
            'legacy adrVersion' => ["adrVersion: 1\nstatus: accepted\nowner: repo", 'metadata-keys-invalid'],
            'legacy ADR status' => ["status: pre-accepted\nowner: repo", 'metadata-status-invalid'],
            'unknown ADR status' => ["status: SyntheticPrivateStatus\nowner: repo", 'metadata-status-invalid'],
            'case-sensitive status' => ["status: Accepted\nowner: repo", 'metadata-status-invalid'],
            'empty status' => ["status: \nowner: repo", 'metadata-entry-invalid'],
            'missing status' => ['owner: repo', 'metadata-keys-invalid'],
            'missing ADR owner' => ['status: accepted', 'metadata-keys-invalid'],
            'duplicate status' => ["status: accepted\nstatus: accepted\nowner: repo", 'metadata-key-duplicate'],
            'ADR key order' => ["owner: repo\nstatus: accepted", 'metadata-keys-invalid'],
        ];

        foreach ($adrCases as $name => [$metadata, $reason]) {
            yield $name => [$adr, "# ADR-0001: Example\n\n```yaml\n{$metadata}\n```\n", $reason];
        }

        yield 'unclosed block' => [$ssot, "# Example\n\n```yaml\nowner: repo\n", 'metadata-block-unclosed'];
        yield 'missing H1' => [$ssot, "## Goal\n\n```yaml\nowner: repo\n```\n", 'h1-missing'];
        yield 'wrong fence language' => [$ssot, "# Example\n\n```json\nowner: repo\n```\n", 'metadata-block-missing'];
        yield 'later block is not metadata' => [
            $ssot,
            "# Example\n\nIntro.\n\n```yaml\nowner: repo\n```\n",
            'metadata-block-missing',
        ];
        yield 'H1 in fenced example is not a document heading' => [
            $ssot,
            "````markdown\n# Example\n\n```yaml\nowner: repo\n```\n````\n",
            'h1-missing',
        ];
    }

    public function testRealHeadingAndMetadataAreIndependentOfOtherYamlAndRuntimeFields(): void
    {
        $root = $this->copyPassFixture();

        $this->setDocument(
            $root,
            'docs/ssot/example.md',
            <<<'MARKDOWN'
<!--
# Not the document heading
-->

```markdown
# Not the document heading either
```

# Example SSoT

```yaml
owner: core/kernel
```

## Runtime contract

The runtime `status` and `schemaVersion` are independent of documentation metadata.

```yaml
schemaVersion: coretsia.example.v1
status: ready
ssotVersion: 42
adrVersion: 7
owner: not-a-package
unknown: example
```
MARKDOWN
            . "\n",
        );

        $this->replace(
            $root . '/docs/ssot/INDEX.md',
            ' — owner: repo — scope: example',
            ' — owner: core/kernel — scope: example,shape-contract',
        );

        $this->append(
            $root . '/docs/adr/ADR-0001-example.md',
            "\n## Runtime example\n\n```yaml\nstatus: ready\nschemaVersion: 5\nunknown: value\n```\n",
        );

        $this->assertPass($this->runGate(['--path=' . $root]));
    }

    public function testOwnerMustAgreeWithIndex(): void
    {
        $root = $this->copyPassFixture();

        $this->replace($root . '/docs/ssot/example.md', 'owner: repo', 'owner: core/kernel');
        $this->replace($root . '/docs/adr/ADR-0001-example.md', 'owner: repo', 'owner: core/contracts');

        $this->assertViolation($this->runGate(['--path=' . $root]), [
            'docs/adr/ADR-0001-example.md: owner-mismatch',
            'docs/ssot/example.md: owner-mismatch',
        ]);
    }

    #[DataProvider('invalidRegistrations')]
    public function testMalformedIndexRegistrationCannotEscapeOrAlias(
        string $entry,
        string $reason,
    ): void {
        $root = $this->copyPassFixture();
        $this->append($root . '/docs/ssot/INDEX.md', $entry . "\n");

        $this->assertViolation($this->runGate(['--path=' . $root]), [
            'docs/ssot/INDEX.md: ' . $reason . ':line-20',
        ]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidRegistrations(): iterable
    {
        $suffix = ' — owner: repo — scope: example';

        yield 'parent traversal' => [
            '- [Escape](./../adr/ADR-0001-example.md)' . $suffix,
            'index-entry-target-invalid',
        ];
        yield 'backslash traversal' => [
            '- [Escape](./..\\adr\\ADR-0001-example.md)' . $suffix,
            'index-entry-target-invalid',
        ];
        yield 'nested target' => ['- [Nested](./nested/example.md)' . $suffix, 'index-entry-target-invalid'];
        yield 'absolute target' => ['- [Absolute](/docs/ssot/example.md)' . $suffix, 'index-entry-target-invalid'];
        yield 'dot alias' => ['- [Alias](././example.md)' . $suffix, 'index-entry-target-invalid'];
        yield 'index self registration' => ['- [Index](./INDEX.md)' . $suffix, 'index-entry-target-invalid'];
        yield 'invalid filename' => ['- [Bad](./a bad.md)' . $suffix, 'index-entry-target-invalid'];
        yield 'invalid owner' => [
            '- [Bad owner](./example.md) — owner: SyntheticPrivateOwner — scope: example',
            'index-owner-invalid',
        ];
        yield 'scope whitespace' => [
            '- [Bad scope](./example.md) — owner: repo — scope: one, two',
            'index-entry-format-invalid',
        ];
        yield 'retired version column' => [
            '- [Legacy](./example.md) — owner: repo — ssotVersion: 1 — scope: example',
            'index-entry-format-invalid',
        ];
    }

    public function testAdrIndexCannotDuplicateDocumentStatusOrVersion(): void
    {
        $root = $this->copyPassFixture();

        $this->append(
            $root . '/docs/adr/INDEX.md',
            "- [Historic ADR](./ADR-0001-example.md) — owner: repo — status: accepted — scope: example\n"
            . "- [Historic ADR](./ADR-0001-example.md) — owner: repo — adrVersion: 1 — scope: example\n",
        );

        $this->assertViolation($this->runGate(['--path=' . $root]), [
            'docs/adr/INDEX.md: index-entry-format-invalid:line-20',
            'docs/adr/INDEX.md: index-entry-format-invalid:line-21',
        ]);
    }

    public function testCaseAliasDoesNotMatchEnumeratedDocument(): void
    {
        $root = $this->copyPassFixture();
        $this->replace($root . '/docs/ssot/INDEX.md', './example.md', './Example.md');

        $this->assertViolation($this->runGate(['--path=' . $root]), [
            'docs/ssot/Example.md: document-missing',
            'docs/ssot/example.md: document-not-registered',
        ]);
    }

    public function testNestedAndInvalidMarkdownFilesAreRejected(): void
    {
        $root = $this->copyPassFixture();
        $document = $this->read($root . '/docs/ssot/example.md');

        self::assertTrue(\mkdir($root . '/docs/ssot/nested'));
        $this->write($root . '/docs/ssot/nested/example.md', $document);
        $this->write($root . '/docs/ssot/a bad.md', $document);
        $this->write($root . '/docs/ssot/other.markdown', $document);

        $this->assertViolation($this->runGate(['--path=' . $root]), [
            'docs/ssot/INDEX.md: document-name-invalid',
            'docs/ssot/INDEX.md: nested-document-unsupported',
        ]);
    }

    public function testSymlinkCannotRegisterDocumentOutsideItsOwningDirectory(): void
    {
        $root = $this->copyPassFixture();
        $target = $this->fixtureRoot('Pass') . '/docs/ssot/example.md';
        $link = $root . '/docs/ssot/link.md';

        self::assertTrue(\function_exists('symlink'), 'Filesystem symlink creation is unavailable.');
        self::assertTrue(@\symlink($target, $link), 'Cannot create fixture symlink.');
        self::assertTrue(\is_link($link));

        $this->append($root . '/docs/ssot/INDEX.md', "- [Link](./link.md) — owner: repo — scope: example\n");

        $this->assertViolation($this->runGate(['--path=' . $root]), [
            'docs/ssot/INDEX.md: document-path-invalid',
            'docs/ssot/link.md: document-missing',
        ]);
    }

    public function testCrossIndexNavigationIsNotADocumentRegistration(): void
    {
        $root = $this->copyPassFixture();

        $this->append(
            $root . '/docs/adr/INDEX.md',
            "\n## Navigation\n\n- [SSoT](../ssot/INDEX.md)\n",
        );
        $this->append(
            $root . '/docs/ssot/INDEX.md',
            "\n## Navigation\n\n- [ADR](../adr/INDEX.md) — owner: repo — scope: navigation\n",
        );

        $this->assertPass($this->runGate(['--path=' . $root]));

        $this->replace(
            $root . '/docs/ssot/INDEX.md',
            "- [Example SSoT](./example.md) — owner: repo — scope: example\n",
            '',
        );

        $this->assertViolation($this->runGate(['--path=' . $root]), [
            'docs/ssot/INDEX.md: index-empty',
            'docs/ssot/example.md: document-not-registered',
        ]);
    }

    #[DataProvider('invalidSupersessions')]
    public function testInvalidSupersessionIsRejected(string $section, string $reason): void
    {
        $root = $this->copyPassFixture();
        $this->addAdr($root, 'ADR-0002-replacement.md', 'accepted');
        $path = 'docs/adr/ADR-0001-example.md';

        $this->setDocument($root, $path, $this->adrDocument('superseded') . $section);

        $this->assertViolation($this->runGate(['--path=' . $root]), [$path . ': ' . $reason]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidSupersessions(): iterable
    {
        $heading = "\n## Superseded by\n\n";
        $replacement = "[Replacement](./ADR-0002-replacement.md)\n";

        yield 'missing section' => ['', 'superseded-section-invalid'];
        yield 'empty section' => [$heading . "No link.\n", 'superseded-link-invalid'];
        yield 'duplicate section' => [$heading . $replacement . $heading . $replacement, 'superseded-section-invalid'];
        yield 'multiple links' => [$heading . $replacement . $replacement, 'superseded-link-invalid'];
        yield 'missing target' => [$heading . "[Missing](./ADR-9999-missing.md)\n", 'superseded-target-missing'];
        yield 'self reference' => [$heading . "[Self](./ADR-0001-example.md)\n", 'superseded-self-reference'];
        yield 'index target' => [$heading . "[Index](./INDEX.md)\n", 'superseded-target-invalid'];
        yield 'traversal' => [$heading . "[Escape](../ssot/example.md)\n", 'superseded-target-invalid'];
        yield 'external target' => [
            $heading . "[External](https://example.invalid/ADR.md)\n",
            'superseded-target-invalid',
        ];
        yield 'fenced link' => [$heading . "```markdown\n" . $replacement . "```\n", 'superseded-link-invalid'];
        yield 'inline code link' => [
            $heading . "`[Replacement](./ADR-0002-replacement.md)`\n",
            'superseded-link-invalid',
        ];
        yield 'comment link' => [$heading . '<!-- ' . \trim($replacement) . " -->\n", 'superseded-link-invalid'];
        yield 'image is not a link' => [$heading . '!' . $replacement, 'superseded-link-invalid'];
    }

    public function testSupersessionUsesOnlyVisibleLinksInTheReplacementSection(): void
    {
        $root = $this->copyPassFixture();
        $this->addAdr($root, 'ADR-0002-replacement.md', 'accepted');

        $this->setDocument(
            $root,
            'docs/adr/ADR-0001-example.md',
            $this->adrDocument('superseded') . <<<'MARKDOWN'

## Superseded by

- [Replacement](./ADR-0002-replacement.md)

<!-- [Not a replacement](./missing.md) -->

```markdown
[Not a replacement](./missing.md)
```

Example: `[Not a replacement](./missing.md)`.

![Image](./missing.md)

## Context

[Unrelated ADR](./missing.md)
MARKDOWN
            . "\n",
        );

        $this->assertPass($this->runGate(['--path=' . $root]));
    }

    public function testSupersessionCycleIsRejectedForEveryMember(): void
    {
        $root = $this->copyPassFixture();
        $this->addAdr($root, 'ADR-0002-replacement.md', 'superseded');

        $this->setDocument(
            $root,
            'docs/adr/ADR-0001-example.md',
            $this->adrDocument('superseded') . "\n## Superseded by\n\n[ADR-0002](./ADR-0002-replacement.md)\n",
        );
        $this->append(
            $root . '/docs/adr/ADR-0002-replacement.md',
            "\n## Superseded by\n\n[ADR-0001](./ADR-0001-example.md)\n",
        );

        $this->assertViolation($this->runGate(['--path=' . $root]), [
            'docs/adr/ADR-0001-example.md: superseded-cycle',
            'docs/adr/ADR-0002-replacement.md: superseded-cycle',
        ]);
    }

    public function testDiagnosticsAreSortedUniqueSafeAndRepeatable(): void
    {
        $root = $this->copyPassFixture();
        $this->setDocument($root, 'docs/adr/ADR-0001-example.md', $this->adrDocument('SyntheticPrivateStatus'));
        $this->replace($root . '/docs/ssot/example.md', 'owner: repo', 'owner: SyntheticPrivateOwner');

        $entry = "- [Missing](./missing.md) — owner: repo — scope: example\n";
        $this->append($root . '/docs/ssot/INDEX.md', \str_repeat($entry, 3));

        $first = $this->runGate(['--path=' . $root]);
        $this->assertViolation($first, [
            'docs/adr/ADR-0001-example.md: metadata-status-invalid',
            'docs/ssot/example.md: metadata-owner-invalid',
            'docs/ssot/missing.md: document-missing',
            'docs/ssot/missing.md: document-registered-multiple-times',
        ]);
        self::assertSame($first, $this->runGate(['--path=' . $root]));
        self::assertStringNotContainsString('SyntheticPrivate', $first['stderr']);
    }

    public function testRelativePathResolutionIsIndependentOfWorkingDirectory(): void
    {
        $this->assertPass(
            $this->runGate(
                ['--path=tools/tests/Fixtures/DocMetadata/Pass'],
                \sys_get_temp_dir(),
            ),
        );
    }

    public function testInvalidPathArgumentsFailWithStableOperationalCode(): void
    {
        $root = $this->fixtureRoot('Pass');
        $outside = \dirname($this->repoRoot());

        self::assertDirectoryExists($outside);
        self::assertFalse(RepositoryContext::containsPath($this->repoRoot(), $outside));

        foreach (
            [
                ['--path=' . $this->fixtureRoot('DoesNotExist')],
                ['--path='],
                ['--path=' . $root, '--path=' . $root],
                ['--path=' . $root . '/docs/ssot/example.md'],
                ['--path=' . $outside],
                ['--path=..'],
                ['--unknown'],
            ] as $arguments
        ) {
            $this->assertOperationalFailure($this->runGate($arguments));
        }
    }

    public function testMissingIndexFailsOperationallyWithoutLeakingPath(): void
    {
        $root = $this->copyPassFixture();
        self::assertTrue(\unlink($root . '/docs/ssot/INDEX.md'));

        $this->assertOperationalFailure($this->runGate(['--path=' . $root]));
    }

    /**
     * @param array{exit:int,stdout:string,stderr:string} $result
     */
    private function assertPass(array $result): void
    {
        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame('', $result['stdout']);
        self::assertSame('', $result['stderr']);
    }

    /**
     * @param array{exit:int,stdout:string,stderr:string} $result
     * @param list<string> $diagnostics
     */
    private function assertViolation(array $result, array $diagnostics): void
    {
        self::assertSame(1, $result['exit']);
        self::assertSame('', $result['stdout']);
        self::assertSame(
            "CORETSIA_DOC_METADATA_INVALID\n" . \implode("\n", $diagnostics) . "\n",
            $result['stderr'],
        );
        $this->assertSafeOutput($result['stderr']);
    }

    /**
     * @param array{exit:int,stdout:string,stderr:string} $result
     */
    private function assertOperationalFailure(array $result): void
    {
        self::assertSame(1, $result['exit']);
        self::assertSame('', $result['stdout']);
        self::assertSame("CORETSIA_DOC_METADATA_GATE_FAILED\n", $result['stderr']);
        $this->assertSafeOutput($result['stderr']);
    }

    private function assertSafeOutput(string $output): void
    {
        self::assertStringNotContainsString($this->repoRoot(), $output);
        self::assertStringNotContainsString('\\', $output);
        self::assertStringNotContainsString('://', $output);
        self::assertStringNotContainsString('unsafe-output', $output);
        self::assertStringNotContainsString('SyntheticPrivate', $output);
    }

    /**
     * @param list<string> $arguments
     * @return array{exit:int,stdout:string,stderr:string}
     */
    private function runGate(array $arguments, ?string $cwd = null): array
    {
        $gate = $this->repoRoot() . '/tools/gates/doc_metadata_gate.php';
        self::assertFileExists($gate);

        $process = \proc_open(
            [\PHP_BINARY, $gate, ...$arguments],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            $cwd ?? $this->repoRoot(),
            null,
            ['bypass_shell' => true],
        );
        self::assertIsResource($process);

        \fclose($pipes[0]);
        $stdout = \stream_get_contents($pipes[1]);
        $stderr = \stream_get_contents($pipes[2]);
        \fclose($pipes[1]);
        \fclose($pipes[2]);

        $exit = \proc_close($process);
        self::assertIsString($stdout);
        self::assertIsString($stderr);

        return [
            'exit' => $exit,
            'stdout' => \str_replace(["\r\n", "\r"], "\n", $stdout),
            'stderr' => \str_replace(["\r\n", "\r"], "\n", $stderr),
        ];
    }

    private function copyPassFixture(): string
    {
        self::assertNull($this->temporaryRoot);
        $this->temporaryRoot = $this->repoRoot() . '/var/doc-metadata-gate-tests/case-' . \bin2hex(\random_bytes(8));

        foreach (['adr', 'ssot'] as $directory) {
            self::assertTrue(\mkdir($this->temporaryRoot . '/docs/' . $directory, 0777, true));
        }

        foreach (
            [
                'docs/adr/ADR-0001-example.md',
                'docs/adr/INDEX.md',
                'docs/ssot/example.md',
                'docs/ssot/INDEX.md',
            ] as $path
        ) {
            $this->write($this->temporaryRoot . '/' . $path, $this->read($this->fixtureRoot('Pass') . '/' . $path));
        }

        return $this->temporaryRoot;
    }

    private function setDocument(string $root, string $path, string $body): void
    {
        $source = $this->read($this->fixtureRoot('Pass') . '/docs/ssot/example.md');
        $heading = \strpos($source, '# Example SSoT');
        self::assertNotFalse($heading);

        $this->write($root . '/' . $path, \substr($source, 0, $heading) . $body);
    }

    private function adrDocument(string $status): string
    {
        return "# ADR: Example\n\n```yaml\nstatus: {$status}\nowner: repo\n```\n";
    }

    private function addAdr(string $root, string $filename, string $status): void
    {
        $this->setDocument($root, 'docs/adr/' . $filename, $this->adrDocument($status));
        $this->append($root . '/docs/adr/INDEX.md', "- [Replacement](./{$filename}) — owner: repo — scope: example\n");
    }

    private function read(string $path): string
    {
        $content = \file_get_contents($path);
        self::assertIsString($content);

        return \str_replace(["\r\n", "\r"], "\n", $content);
    }

    private function write(string $path, string $content): void
    {
        self::assertSame(\strlen($content), \file_put_contents($path, $content));
    }

    private function append(string $path, string $content): void
    {
        $this->write($path, $this->read($path) . $content);
    }

    private function replace(string $path, string $from, string $to): void
    {
        $content = \str_replace($from, $to, $this->read($path), $count);
        self::assertSame(1, $count);
        $this->write($path, $content);
    }

    private function removeTree(string $root): void
    {
        if (!\is_dir($root)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                self::assertTrue(\rmdir($entry->getPathname()));
            } else {
                self::assertTrue(\unlink($entry->getPathname()));
            }
        }

        self::assertTrue(\rmdir($root));
    }

    private function fixtureRoot(string $fixture): string
    {
        return $this->repoRoot() . '/tools/tests/Fixtures/DocMetadata/' . $fixture;
    }

    private function repoRoot(): string
    {
        return RepositoryContext::discoverFrom(__DIR__)->repoRoot();
    }
}
