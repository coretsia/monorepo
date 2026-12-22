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

use Coretsia\Tools\Support\DeterministicFile;
use Coretsia\Tools\Support\GateRuntime;
use Coretsia\Tools\Support\MarkdownSectionReader;
use Coretsia\Tools\Support\RepositoryContext;

require_once __DIR__ . '/../support/GateRuntime.php';

$argv = isset($_SERVER['argv']) && \is_array($_SERVER['argv'])
    ? $_SERVER['argv']
    : [];

exit(GateRuntime::execute(
    'CORETSIA_DOC_METADATA_INVALID',
    'CORETSIA_DOC_METADATA_GATE_FAILED',
    static function (RepositoryContext $repository) use ($argv): array {
        $scanRoot = GateRuntime::resolveOptionalRepositoryScanRoot(
            $repository,
            $argv,
        ) ?? $repository->repoRoot();

        return \array_merge(
            coretsia_doc_metadata_gate_validate_index(
                $repository,
                $scanRoot,
                'docs/ssot/INDEX.md',
                false,
            ),
            coretsia_doc_metadata_gate_validate_index(
                $repository,
                $scanRoot,
                'docs/adr/INDEX.md',
                true,
            ),
        );
    },
));

/**
 * @return list<string>
 */
function coretsia_doc_metadata_gate_validate_index(
    RepositoryContext $repository,
    string $scanRoot,
    string $indexRelPath,
    bool $isAdr,
): array {
    $indexDir = \dirname($indexRelPath);

    foreach ([$scanRoot . '/docs', $scanRoot . '/' . $indexDir] as $candidate) {
        if (\is_link($candidate)) {
            return [$indexRelPath . ': document-directory-path-invalid'];
        }

        if (!\is_dir($candidate)) {
            throw new \RuntimeException('document-directory-missing');
        }

        if (coretsia_doc_metadata_gate_canonical_path($repository, $scanRoot, $candidate, true) === null) {
            return [$indexRelPath . ': document-directory-path-invalid'];
        }
    }

    $indexCandidate = $scanRoot . '/' . $indexRelPath;

    if (\is_link($indexCandidate)) {
        return [$indexRelPath . ': index-path-invalid'];
    }

    if (!\is_file($indexCandidate) || !\is_readable($indexCandidate)) {
        throw new \RuntimeException('index-missing');
    }

    $indexPath = coretsia_doc_metadata_gate_canonical_path($repository, $scanRoot, $indexCandidate, false);
    if ($indexPath === null) {
        return [$indexRelPath . ': index-path-invalid'];
    }

    $parsed = coretsia_doc_metadata_gate_parse_index_entries(
        DeterministicFile::readBytesExact($indexPath),
        $indexRelPath,
        $isAdr,
    );

    $scanned = coretsia_doc_metadata_gate_scan_documents(
        $repository,
        $scanRoot,
        $indexRelPath,
    );

    $entries = $parsed['entries'];
    $files = $scanned['files'];
    $diagnostics = \array_merge($parsed['diagnostics'], $scanned['diagnostics']);

    if ($entries === []) {
        $diagnostics[] = $indexRelPath . ': index-empty';
    }

    /** @var array<string, int> $registered */
    $registered = [];

    /** @var array<string, list<string>> $indexOwners */
    $indexOwners = [];

    foreach ($entries as $entry) {
        $filename = $entry['filename'];
        $targetRelPath = $indexDir . '/' . $filename;
        $registered[$filename] = ($registered[$filename] ?? 0) + 1;

        if ($registered[$filename] === 2) {
            $diagnostics[] = $targetRelPath . ': document-registered-multiple-times';
        }

        // Match enumerated filenames, not filesystem aliases. In particular a
        // differently cased registration must not pass on Windows alone.
        if (!isset($files[$filename])) {
            $diagnostics[] = $targetRelPath . ': document-missing';
            continue;
        }

        $indexOwners[$filename][] = $entry['owner'];
    }

    /** @var array<string, string> $supersessions */
    $supersessions = [];

    foreach ($files as $filename => $documentPath) {
        $targetRelPath = $indexDir . '/' . $filename;

        if (!isset($registered[$filename])) {
            $diagnostics[] = $targetRelPath . ': document-not-registered';
        }

        $content = DeterministicFile::readBytesExact($documentPath);
        $metadata = coretsia_doc_metadata_gate_parse_document_metadata($content, $isAdr);

        if ($metadata['reason'] !== null) {
            $diagnostics[] = $targetRelPath . ': ' . $metadata['reason'];
            continue;
        }

        foreach ($indexOwners[$filename] ?? [] as $indexOwner) {
            if ($metadata['owner'] !== $indexOwner) {
                $diagnostics[] = $targetRelPath . ': owner-mismatch';
                break;
            }
        }

        if ($isAdr && $metadata['status'] === 'superseded') {
            $replacement = coretsia_doc_metadata_gate_parse_supersession($content);

            if ($replacement['reason'] !== null) {
                $diagnostics[] = $targetRelPath . ': ' . $replacement['reason'];
                continue;
            }

            $target = $replacement['filename'];
            if ($target === $filename) {
                $diagnostics[] = $targetRelPath . ': superseded-self-reference';
                continue;
            }

            if ($target === null || !isset($files[$target])) {
                $diagnostics[] = $targetRelPath . ': superseded-target-missing';
                continue;
            }

            $supersessions[$filename] = $target;
        }
    }

    foreach (coretsia_doc_metadata_gate_supersession_cycles($supersessions) as $filename) {
        $diagnostics[] = $indexDir . '/' . $filename . ': superseded-cycle';
    }

    $diagnostics = \array_values(\array_unique($diagnostics));
    \sort($diagnostics, \SORT_STRING);

    return $diagnostics;
}

/**
 * Resolve an existing entry without accepting symlinks, junction aliases,
 * different spellings or escapes from the contained scan root.
 */
function coretsia_doc_metadata_gate_canonical_path(
    RepositoryContext $repository,
    string $scanRoot,
    string $candidate,
    bool $directory,
): ?string {
    if (\is_link($candidate)) {
        return null;
    }

    try {
        $resolved = $directory
            ? $repository->resolveExistingDirectory($candidate)
            : $repository->resolveExistingFile($candidate);
    } catch (\RuntimeException) {
        return null;
    }

    if (
        !RepositoryContext::containsPath($scanRoot, $resolved)
        || $candidate !== RepositoryContext::normalizePath($resolved)
    ) {
        return null;
    }

    return $resolved;
}

/**
 * Enumerate physical Markdown files in the owning directory. Directories
 * named *.md are not documents, but nested Markdown files are unsupported.
 *
 * @return array{files:array<string,string>,diagnostics:list<string>}
 */
function coretsia_doc_metadata_gate_scan_documents(
    RepositoryContext $repository,
    string $scanRoot,
    string $indexRelPath,
): array {
    $directory = $scanRoot . '/' . \dirname($indexRelPath);

    /** @var array<string, string> $files */
    $files = [];
    $diagnostics = [];

    $directories = [
        ['path' => $directory, 'nested' => false],
    ];

    while ($directories !== []) {
        $current = \array_pop($directories);
        $names = @\scandir($current['path']);

        if ($names === false) {
            throw new \RuntimeException('document-directory-scan-failed');
        }

        foreach ($names as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $candidate = $current['path'] . '/' . $name;

            if (\is_link($candidate)) {
                $diagnostics[] = $indexRelPath . ': document-path-invalid';
                continue;
            }

            if (\is_dir($candidate)) {
                $resolved = coretsia_doc_metadata_gate_canonical_path(
                    $repository,
                    $scanRoot,
                    $candidate,
                    true,
                );

                if ($resolved === null) {
                    $diagnostics[] = $indexRelPath . ': document-directory-path-invalid';
                    continue;
                }

                $directories[] = ['path' => $resolved, 'nested' => true];
                continue;
            }

            $lowerName = \strtolower($name);
            if (!\str_ends_with($lowerName, '.md') && !\str_ends_with($lowerName, '.markdown')) {
                continue;
            }

            if ($current['nested']) {
                $diagnostics[] = $indexRelPath . ': nested-document-unsupported';
                continue;
            }

            if ($name === 'INDEX.md') {
                continue;
            }

            if (!coretsia_doc_metadata_gate_valid_filename($name)) {
                $diagnostics[] = $indexRelPath . ': document-name-invalid';
                continue;
            }

            $resolved = coretsia_doc_metadata_gate_canonical_path(
                $repository,
                $scanRoot,
                $candidate,
                false,
            );

            if ($resolved === null) {
                $diagnostics[] = $indexRelPath . ': document-path-invalid';
                continue;
            }

            if (!\is_readable($resolved)) {
                throw new \RuntimeException('document-unreadable');
            }

            $files[$name] = $resolved;
        }
    }

    \uksort($files, 'strcmp');

    return [
        'files' => $files,
        'diagnostics' => $diagnostics,
    ];
}

/**
 * @return array{
 *     entries:list<array{filename:string,owner:string}>,
 *     diagnostics:list<string>
 * }
 */
function coretsia_doc_metadata_gate_parse_index_entries(
    string $indexContent,
    string $indexRelPath,
    bool $isAdr,
): array {
    $lines = coretsia_doc_metadata_gate_lines($indexContent);

    /** @var list<array{filename:string,owner:string}> $entries */
    $entries = [];
    $diagnostics = [];
    $previousFilename = null;
    $navigationTarget = $isAdr ? '../ssot/INDEX.md' : '../adr/INDEX.md';

    foreach (coretsia_doc_metadata_gate_visible_lines($lines) as $offset => $visible) {
        if (\preg_match('/\A {0,3}##[ \t]+\S/u', $visible) === 1) {
            $previousFilename = null;
        }

        // A malformed registration must not disappear just because its link,
        // list marker, metadata suffix or relative path is invalid.
        $linkLike = \preg_match('/\A[ \t]*(?:(?:[-*+]|[0-9]+[.)])[ \t]*)?\[/u', $visible) === 1;
        $registrationLike = \preg_match('/\A[ \t]*(?:[-*+]|[0-9]+[.)])[ \t]++(?!`)/u', $visible) === 1
            && (
                \str_contains($visible, '](./')
                || \str_contains($visible, ' — owner:')
                || \str_contains($visible, ' — scope:')
            );

        if (!$linkLike && !$registrationLike) {
            continue;
        }

        $lineDiagnostic = $indexRelPath . ': index-entry-format-invalid:line-' . (string) ($offset + 1);

        if (
            \preg_match('/\A- \[([^]\r\n]+)]\(([^)\r\n]+)\)(.*)\z/u', $lines[$offset], $link) !== 1
            || \trim($link[1]) === ''
        ) {
            $diagnostics[] = $lineDiagnostic;
            continue;
        }

        $target = $link[2];

        // Cross-index navigation is not a registration in this index.
        if ($target === $navigationTarget) {
            if ($link[3] !== '' && $link[3] !== ' — owner: repo — scope: navigation') {
                $diagnostics[] = $lineDiagnostic;
            }

            continue;
        }

        if (
            !\str_starts_with($target, './')
            || !coretsia_doc_metadata_gate_valid_filename(\substr($target, 2))
            || $target === './INDEX.md'
        ) {
            $diagnostics[] = $indexRelPath . ': index-entry-target-invalid:line-' . (string) ($offset + 1);
            continue;
        }

        if (
            \preg_match(
                '/\A — owner: (\S+) — scope: [a-z0-9]+(?:-[a-z0-9]+)*(?:,[a-z0-9]+(?:-[a-z0-9]+)*)*\z/u',
                $link[3],
                $metadata,
            ) !== 1
        ) {
            $diagnostics[] = $lineDiagnostic;
            continue;
        }

        if (!coretsia_doc_metadata_gate_valid_owner($metadata[1])) {
            $diagnostics[] = $indexRelPath . ': index-owner-invalid:line-' . (string) ($offset + 1);
            continue;
        }

        $filename = \substr($target, 2);

        if ($previousFilename !== null && \strcmp($previousFilename, $filename) > 0) {
            $diagnostics[] = $indexRelPath . ': index-entry-order-invalid:line-' . (string) ($offset + 1);
        }

        $previousFilename = $filename;
        $entries[] = [
            'filename' => $filename,
            'owner' => $metadata[1],
        ];
    }

    return [
        'entries' => $entries,
        'diagnostics' => $diagnostics,
    ];
}

function coretsia_doc_metadata_gate_valid_filename(string $filename): bool
{
    return \preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]*\.md\z/D', $filename) === 1;
}

function coretsia_doc_metadata_gate_valid_owner(string $owner): bool
{
    // Match the canonical lexical package ID shape without runtime discovery.
    return $owner === 'repo'
        || \preg_match('~\A[a-z0-9]+(?:[._-][a-z0-9]+)*/[a-z0-9]+(?:[._-][a-z0-9]+)*\z~', $owner) === 1;
}

/**
 * @return array{owner:string|null,status:string|null,reason:string|null}
 */
function coretsia_doc_metadata_gate_parse_document_metadata(string $content, bool $isAdr): array
{
    $lines = coretsia_doc_metadata_gate_lines($content);

    $h1Line = null;

    foreach (coretsia_doc_metadata_gate_visible_lines($lines) as $offset => $visible) {
        if (
            \preg_match('/\A {0,3}#[ \t]+\S.*\z/u', $visible) === 1
            && \preg_match('/\A {0,3}#[ \t]+\S/u', $lines[$offset]) === 1
        ) {
            $h1Line = $offset;
            break;
        }
    }

    $invalid = static fn (string $reason): array => [
        'owner' => null,
        'status' => null,
        'reason' => $reason,
    ];

    if ($h1Line === null) {
        return $invalid('h1-missing');
    }

    $i = $h1Line + 1;
    $count = \count($lines);

    while ($i < $count && \trim($lines[$i]) === '') {
        $i++;
    }

    if ($i >= $count || \preg_match('/\A {0,3}```yaml[ \t]*\z/', $lines[$i]) !== 1) {
        return $invalid('metadata-block-missing');
    }

    $start = ++$i;

    while ($i < $count && \preg_match('/\A {0,3}```[ \t]*\z/', $lines[$i]) !== 1) {
        $i++;
    }

    if ($i >= $count) {
        return $invalid('metadata-block-unclosed');
    }

    /** @var array<string, string> $metadata */
    $metadata = [];

    for ($line = $start; $line < $i; $line++) {
        if (\preg_match('/\A([A-Za-z][A-Za-z0-9]*): ([^\s#]+)\z/u', $lines[$line], $match) !== 1) {
            return $invalid('metadata-entry-invalid');
        }

        if (\array_key_exists($match[1], $metadata)) {
            return $invalid('metadata-key-duplicate');
        }

        $metadata[$match[1]] = $match[2];
    }

    // An exact ordered key list also rejects the retired versions, SSoT
    // status, unknown keys, missing keys and alternate key ordering.
    $expectedKeys = $isAdr ? ['status', 'owner'] : ['owner'];
    if (\array_keys($metadata) !== $expectedKeys) {
        return $invalid('metadata-keys-invalid');
    }

    if (!coretsia_doc_metadata_gate_valid_owner($metadata['owner'])) {
        return $invalid('metadata-owner-invalid');
    }

    $status = $metadata['status'] ?? null;
    if ($isAdr && !\in_array($status, ['proposed', 'accepted', 'superseded', 'rejected', 'deprecated'], true)) {
        return $invalid('metadata-status-invalid');
    }

    return [
        'owner' => $metadata['owner'],
        'status' => $status,
        'reason' => null,
    ];
}

/**
 * @return array{filename:string|null,reason:string|null}
 */
function coretsia_doc_metadata_gate_parse_supersession(string $content): array
{
    // Only visible Markdown participates. Keep heading-boundary extraction
    // in the canonical section reader, including repeated sections.
    $visible = \implode(
        "\n",
        coretsia_doc_metadata_gate_visible_lines(
            coretsia_doc_metadata_gate_lines($content),
        ),
    );
    $sections = MarkdownSectionReader::sections($visible, '## Superseded by');

    if (\count($sections) !== 1) {
        return ['filename' => null, 'reason' => 'superseded-section-invalid'];
    }

    $targets = [];

    foreach (coretsia_doc_metadata_gate_lines($sections[0]) as $line) {
        if (\preg_match('/\A(?: {4}|\t)/', $line) === 1) {
            continue;
        }

        // An image is not an ADR link, even when its alt text contains
        // Markdown link syntax. Preserve the destination of an outer link.
        $line = \preg_replace(
            '/!(\[(?:[^\[\]\\\\\r\n]|\\\\[^\r\n]|(?1))*])\([^)\r\n]*\)/u',
            ' ',
            $line,
        );

        if ($line === null) {
            throw new \RuntimeException('superseded-section-lines-invalid');
        }

        $matched = \preg_match_all('/(?<![!\\\\])\[[^]\r\n]+]\(([^)\r\n]+)\)/u', $line, $links);
        if ($matched === false) {
            throw new \RuntimeException('superseded-section-lines-invalid');
        }

        foreach ($links[1] as $link) {
            $targets[] = $link;
        }
    }

    if (\count($targets) !== 1) {
        return ['filename' => null, 'reason' => 'superseded-link-invalid'];
    }

    $filename = \str_starts_with($targets[0], './')
        ? \substr($targets[0], 2)
        : $targets[0];

    if (!coretsia_doc_metadata_gate_valid_filename($filename) || $filename === 'INDEX.md') {
        return ['filename' => null, 'reason' => 'superseded-target-invalid'];
    }

    return ['filename' => $filename, 'reason' => null];
}

/**
 * @param array<string,string> $supersessions
 * @return list<string>
 */
function coretsia_doc_metadata_gate_supersession_cycles(array $supersessions): array
{
    /** @var array<string, true> $complete */
    $complete = [];
    /** @var array<string, true> $cycles */
    $cycles = [];

    foreach (\array_keys($supersessions) as $start) {
        $path = [];
        $positions = [];
        $current = $start;

        while (isset($supersessions[$current]) && !isset($complete[$current])) {
            if (isset($positions[$current])) {
                foreach (\array_slice($path, $positions[$current]) as $filename) {
                    $cycles[$filename] = true;
                }
                break;
            }

            $positions[$current] = \count($path);
            $path[] = $current;
            $current = $supersessions[$current];
        }

        foreach ($path as $filename) {
            $complete[$filename] = true;
        }
    }

    $filenames = \array_keys($cycles);
    \sort($filenames, \SORT_STRING);

    return $filenames;
}

/**
 * @return list<string>
 */
function coretsia_doc_metadata_gate_lines(string $content): array
{
    $lines = \preg_split('/\R/u', $content);
    if (!\is_array($lines)) {
        throw new \RuntimeException('markdown-lines-invalid');
    }

    return $lines;
}

/**
 * Exclude fenced examples, inline code and HTML comments (including license
 * headers) from heading/link recognition. Preserve original line offsets
 * and prevent excluded content from joining adjacent Markdown syntax.
 *
 * @param list<string> $lines
 * @return array<int,string>
 */
function coretsia_doc_metadata_gate_visible_lines(array $lines): array
{
    $visible = [];
    $fenceChar = null;
    $fenceLength = 0;
    $inComment = false;
    $commentBlock = false;
    $inlineEnd = null;

    foreach ($lines as $offset => $line) {
        $rest = $line;
        $text = '';

        if ($inlineEnd !== null) {
            if ($offset < $inlineEnd['line']) {
                $visible[$offset] = ' ';
                continue;
            }

            $rest = \substr($line, $inlineEnd['column']);
            $text = '`';
            $inlineEnd = null;
        } else {
            $isFence = \preg_match('/\A {0,3}(`{3,}|~{3,})(.*)\z/', $line, $match) === 1
                && ($match[1][0] !== '`' || !\str_contains($match[2], '`'));

            if ($fenceChar !== null) {
                if (
                    $isFence
                    && $match[1][0] === $fenceChar
                    && \strlen($match[1]) >= $fenceLength
                    && \trim($match[2]) === ''
                ) {
                    $fenceChar = null;
                    $fenceLength = 0;
                }

                $visible[$offset] = '';
                continue;
            }

            if (!$inComment && $isFence) {
                $fenceChar = $match[1][0];
                $fenceLength = \strlen($match[1]);

                $visible[$offset] = '';
                continue;
            }
        }

        while ($rest !== '') {
            if ($inComment) {
                $end = \strpos($rest, '-->');

                if ($end === false) {
                    break;
                }

                if ($commentBlock) {
                    $inComment = false;
                    $commentBlock = false;
                    break;
                }

                if ($text === '') {
                    $text = '<!-- -->';
                }

                $rest = \substr($rest, $end + 3);
                $inComment = false;
                continue;
            }

            $matched = \preg_match(
                '/<!--|(?<!`)`+(?!`)/',
                $rest,
                $token,
                \PREG_OFFSET_CAPTURE,
            );

            if ($matched === false) {
                throw new \RuntimeException('markdown-token-invalid');
            }

            if ($matched === 0) {
                $text .= $rest;
                break;
            }

            [$marker, $start] = $token[0];
            $text .= \substr($rest, 0, $start);
            $rest = \substr($rest, $start + \strlen($marker));

            if ($marker === '<!--') {
                $commentBlock = \preg_match('/\A {0,3}\z/', $text) === 1;
                $text .= '<!-- -->';
                $inComment = true;
                continue;
            }

            $closing = coretsia_doc_metadata_gate_inline_code_end(
                $lines,
                $offset,
                $rest,
                $marker,
            );

            if ($closing === null) {
                $text .= $marker;
                continue;
            }

            // Leave a non-link placeholder without joining adjacent syntax.
            $text .= '`';

            if ($closing['line'] === $offset) {
                $rest = \substr($rest, $closing['column']);
                continue;
            }

            $inlineEnd = $closing;
            break;
        }

        $visible[$offset] = $text;
    }

    return $visible;
}

/**
 * @param list<string> $lines
 * @return array{line:int,column:int}|null
 */
function coretsia_doc_metadata_gate_inline_code_end(
    array $lines,
    int $offset,
    string $rest,
    string $marker,
): ?array {
    $pattern = '/(?<!`)' . \preg_quote($marker, '/') . '(?!`)/';
    $count = \count($lines);

    for ($line = $offset; $line < $count; $line++) {
        if ($line !== $offset) {
            $rest = $lines[$line];

            // Inline code cannot span a new paragraph or block boundary.
            if (
                \trim($rest) === ''
                || \preg_match(
                    '/\A {0,3}(?:#{1,6}[ \t]|>|(?:[-+*]|[0-9]+[.)])[ \t]|`{3,}|~{3,})/',
                    $rest,
                ) === 1
            ) {
                break;
            }
        }

        $matched = \preg_match(
            $pattern,
            $rest,
            $match,
            \PREG_OFFSET_CAPTURE,
        );

        if ($matched === false) {
            throw new \RuntimeException('markdown-inline-code-invalid');
        }

        if ($matched === 1) {
            return [
                'line' => $line,
                'column' => $match[0][1] + \strlen($marker),
            ];
        }
    }

    return null;
}
