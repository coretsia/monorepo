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

namespace Coretsia\Kernel\Tests\Contract;

use PHPUnit\Framework\TestCase;

final class KernelOpsHasNoRedactionOrCliDependencyContractTest extends TestCase
{
    /**
     * @var array<string, string>
     */
    private const array FORBIDDEN_CODE_PATTERNS = [
        'SensitiveDataRedactorInterface' => '/\bSensitiveDataRedactorInterface\b/',
        'redactor-or-redaction-service' => '/\b[A-Za-z_][A-Za-z0-9_]*(?:Redactor|Redaction)[A-Za-z0-9_]*\b/',
        'platform-namespace' => '/\bCoretsia\\\\Platform\\\\/',
        'contracts-cli-namespace' => '/\bCoretsia\\\\+Contracts\\\\+Cli(?![A-Za-z0-9_\x80-\xff])/i',
        'symfony-console-namespace' => '/\bSymfony\\\\Component\\\\Console\\\\/',
        'cli-output-interface' => '/\bOutputInterface\b/',
        'cli-input-interface' => '/\bInputInterface\b/',
        'cli-formatter' => '/\b[A-Za-z_][A-Za-z0-9_]*Formatter[A-Za-z0-9_]*\b/',
        'ansi-or-terminal' => '/\b(?:Ansi|Terminal)[A-Za-z0-9_]*\b/',
    ];

    /**
     * @var array<string, string>
     */
    private const array FORBIDDEN_SOURCE_PATTERNS = [
        'platform-redaction-package-path' => '~(?:^|[^A-Za-z0-9_])platform/redaction(?:[^A-Za-z0-9_]|$)~i',
        'platform-redaction-composer-package' => '~\bcoretsia/platform-redaction\b~i',
        'platform-redaction-namespace' => '~\bCoretsia\\\\Platform\\\\Redaction(?:\\\\|\b)~',
        'platform-namespace' => '~\bCoretsia\\\\Platform\\\\~',
        'contracts-cli-namespace' => '~\bCoretsia\\\\+Contracts\\\\+Cli(?![A-Za-z0-9_\x80-\xff])~i',
        'symfony-console-namespace' => '~\bSymfony\\\\Component\\\\Console\\\\~',
        'cli-output-or-input' => '~\b(?:OutputInterface|InputInterface)\b~',
        'cli-formatter' => '~\b[A-Za-z_][A-Za-z0-9_]*Formatter[A-Za-z0-9_]*\b~',
        'ansi-or-terminal' => '~\b(?:Ansi|Terminal)[A-Za-z0-9_]*\b~',
    ];

    public function testKernelOpsHasNoRedactionOrCliDependency(): void
    {
        $violations = [];

        foreach (self::kernelOpsSourceFiles() as $file) {
            $source = \file_get_contents($file);

            self::assertIsString($source);

            $withoutComments = self::phpWithoutComments($source);
            $code = self::phpCodeWithoutCommentsAndStrings($source);
            $relativePath = self::relativeToKernelRoot($file);

            foreach (self::FORBIDDEN_CODE_PATTERNS as $label => $pattern) {
                if (!self::matchesForbiddenDependency($relativePath, $label, $pattern, $code)) {
                    continue;
                }

                $violations[] = $relativePath . ': forbidden Kernel Ops dependency: ' . $label;
            }

            foreach (self::FORBIDDEN_SOURCE_PATTERNS as $label => $pattern) {
                if (!self::matchesForbiddenDependency($relativePath, $label, $pattern, $withoutComments)) {
                    continue;
                }

                $violations[] = $relativePath . ': forbidden Kernel Ops dependency: ' . $label;
            }
        }

        \sort($violations, \SORT_STRING);

        self::assertSame(
            [],
            $violations,
            "Kernel Ops must remain transport-neutral and safe by construction without unreviewed CLI or redaction dependencies.\n"
            . \implode("\n", $violations),
        );
    }

    public function testContractsCliNamespaceExceptionIsRestrictedToExactConsoleHostDependency(): void
    {
        $host = 'src/Ops/KernelOpsHostBooter.php';
        $label = 'contracts-cli-namespace';
        $allowed = 'Coretsia\\Contracts\\Cli\\Discovery\\CommandAvailabilityContextInterface';

        $otherFiles = [
            'src/Ops/KernelOpsFacade.php',
            'src/Provider/KernelServiceFactory.php',
            'src/Ops/KernelOpsHostBooterOther.php',
            'src/Ops/Support/KernelOpsHostBooter.php',
        ];

        $forbidden = [
            $allowed . 'Extra',
            $allowed . '\\Nested',
            'Other\\' . $allowed,
            \strtolower($allowed),
            'Coretsia\\Contracts\\Cli\\Discovery\\Nested\\CommandAvailabilityContextInterface',
            'Coretsia\\Contracts\\Cli\\Command\\CommandInterface',
            'Coretsia\\Contracts\\Cli\\Input\\InputInterface',
            'Coretsia\\Contracts\\Cli\\Output\\OutputInterface',
            'Coretsia\\Contracts\\Cli',
            'Coretsia\\Contracts\\Cli\\{Discovery\\CommandAvailabilityContextInterface, Command\\CommandInterface}',
            \str_replace('\\', '\\\\', 'Coretsia\\Contracts\\Cli\\Command\\CommandInterface'),
        ];

        foreach (
            [
                self::FORBIDDEN_CODE_PATTERNS[$label],
                self::FORBIDDEN_SOURCE_PATTERNS[$label],
            ] as $pattern
        ) {
            foreach (
                [
                    $allowed,
                    '\\' . $allowed,
                    \str_replace('\\', '\\\\', $allowed),
                ] as $reference
            ) {
                self::assertFalse(
                    self::matchesForbiddenDependency($host, $label, $pattern, $reference),
                );

                foreach ($otherFiles as $file) {
                    self::assertTrue(
                        self::matchesForbiddenDependency($file, $label, $pattern, $reference),
                        $file . ' must not use the Console host-specific exception.',
                    );
                }
            }

            foreach ($forbidden as $reference) {
                self::assertTrue(
                    self::matchesForbiddenDependency($host, $label, $pattern, $reference),
                    $reference,
                );
                self::assertTrue(
                    self::matchesForbiddenDependency(
                        $host,
                        $label,
                        $pattern,
                        'use ' . $allowed . '; use ' . $reference . ';',
                    ),
                    $reference,
                );
            }
        }
    }

    public function testContractsCliNamespaceExceptionRejectsAliasedAndGroupedDependencies(): void
    {
        $host = 'src/Ops/KernelOpsHostBooter.php';
        $label = 'contracts-cli-namespace';
        $allowed = 'Coretsia\\Contracts\\Cli\\Discovery\\CommandAvailabilityContextInterface';

        $forbiddenSources = [
            'use ' . $allowed . ' as Availability; Availability\\Nested::class;',
            'use ' . $allowed . '; CommandAvailabilityContextInterface\\Nested::class;',
            'use Coretsia\\Contracts; Contracts\\Cli\\Command\\CommandInterface::class;',
            'use Coretsia\\Contracts as Ports; Ports\\Cli\\Command\\CommandInterface::class;',
            'use Coretsia as Framework; Framework\\Contracts\\Cli\\Command\\CommandInterface::class;',
            'use Coretsia\\Contracts\\{Cli\\Command\\CommandInterface};',
            'use Coretsia\\{Contracts\\Cli\\Command\\CommandInterface};',
            'use Coretsia\\Contracts\\{Cli\\Discovery\\CommandAvailabilityContextInterface as Availability};'
            . ' Availability\\Nested::class;',
            'use Coretsia\\Contracts\\{Cli as ConsoleContracts};'
            . ' ConsoleContracts\\Command\\CommandInterface::class;',
            'use ' . $allowed . ';'
            . ' use Coretsia\\Contracts as Ports; Ports\\Cli\\Command\\CommandInterface::class;',
        ];

        $allowedSources = [
            'use ' . $allowed . ' as Availability; Availability::class;',
            'use Coretsia\\Contracts as Ports;'
            . ' Ports\\Cli\\Discovery\\CommandAvailabilityContextInterface::class;',
        ];

        foreach (
            [
                self::FORBIDDEN_CODE_PATTERNS[$label],
                self::FORBIDDEN_SOURCE_PATTERNS[$label],
            ] as $pattern
        ) {
            foreach (
                [
                    $host,
                    'src/Ops/KernelOpsFacade.php',
                    'src/Provider/KernelServiceFactory.php',
                ] as $file
            ) {
                foreach ($forbiddenSources as $source) {
                    self::assertTrue(
                        self::matchesForbiddenDependency($file, $label, $pattern, $source),
                        $file . ': ' . $source,
                    );
                }

                foreach ($allowedSources as $source) {
                    self::assertSame(
                        $file !== $host,
                        self::matchesForbiddenDependency($file, $label, $pattern, $source),
                        $file . ': ' . $source,
                    );
                }

                self::assertFalse(
                    self::matchesForbiddenDependency(
                        $file,
                        $label,
                        $pattern,
                        'use Coretsia\\Contracts as Ports; Ports\\Config\\ConfigRepositoryInterface::class;',
                    ),
                );
            }
        }
    }

    public function testKernelPackageDoesNotRequirePlatformOrRedactionPackage(): void
    {
        $composerPath = self::kernelRoot() . '/composer.json';

        self::assertFileExists($composerPath);

        $contents = \file_get_contents($composerPath);

        self::assertIsString($contents);

        $composer = \json_decode($contents, true, 512, \JSON_THROW_ON_ERROR);

        self::assertIsArray($composer);

        foreach (['require', 'require-dev'] as $section) {
            $requirements = $composer[$section] ?? [];

            self::assertIsArray($requirements);

            foreach (\array_keys($requirements) as $package) {
                self::assertIsString($package);
                self::assertFalse(
                    \str_starts_with($package, 'coretsia/platform-'),
                    $section . ' must not introduce platform package dependency "' . $package . '" into core/kernel.',
                );
                self::assertNotSame('coretsia/platform-redaction', $package);
            }
        }

        self::assertStringNotContainsString('platform/redaction', $contents);
    }

    public function testKernelOpsDoesNotResolveAnyRedactionService(): void
    {
        foreach (self::kernelOpsSourceFiles() as $file) {
            $source = \file_get_contents($file);

            self::assertIsString($source);

            $code = self::phpWithoutComments($source);

            self::assertDoesNotMatchRegularExpression(
                '/(?:->get|::service|::[A-Za-z_][A-Za-z0-9_]*Service)\s*\([^;]*(?:redactor|redaction)/is',
                $code,
                self::relativeToKernelRoot($file) . ' must not resolve a redaction service.',
            );
        }
    }

    private static function matchesForbiddenDependency(
        string $relativePath,
        string $label,
        string $pattern,
        string $source,
    ): bool {
        if ($label === 'contracts-cli-namespace') {
            $source = self::withExpandedContractsCliReferences($source);
        }

        if (
            $relativePath === 'src/Ops/KernelOpsHostBooter.php'
            && $label === 'contracts-cli-namespace'
        ) {
            $source = \preg_replace(
                '~(?<![A-Za-z0-9_\\\\\x80-\xff])\\\\*Coretsia\\\\+Contracts\\\\+Cli\\\\+'
                . 'Discovery\\\\+CommandAvailabilityContextInterface(?![A-Za-z0-9_\\\\\x80-\xff])~',
                ' ',
                $source,
            );

            self::assertIsString($source);
        }

        $result = \preg_match($pattern, $source);

        self::assertIsInt($result);

        return $result === 1;
    }

    private static function withExpandedContractsCliReferences(string $source): string
    {
        self::assertIsInt(
            \preg_match_all(
                '~\buse\s+(\\\\?Coretsia(?:\\\\Contracts)?\\\\)\s*\{([^{};]+)}\s*;~i',
                $source,
                $groups,
                \PREG_SET_ORDER,
            ),
        );

        foreach ($groups as $group) {
            foreach (\explode(',', $group[2]) as $member) {
                $member = \preg_replace('/^(?:function|const)\s+/i', '', \trim($member));

                self::assertIsString($member);

                if ($member !== '') {
                    $source .= "\nuse " . $group[1] . $member . ';';
                }
            }
        }

        self::assertIsInt(
            \preg_match_all(
                '~\buse\s+([^{};]+);~i',
                $source,
                $imports,
            ),
        );

        $expanded = $source;

        foreach ($imports[1] as $importList) {
            foreach (\explode(',', $importList) as $import) {
                $matched = \preg_match(
                    '~^\s*(\\\\?Coretsia(?:\\\\Contracts(?:\\\\Cli\\\\Discovery\\\\'
                    . 'CommandAvailabilityContextInterface)?)?)'
                    . '(?:\s+as\s+([A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*))?\s*$~i',
                    $import,
                    $match,
                );

                self::assertIsInt($matched);

                if ($matched !== 1) {
                    continue;
                }

                $fqcn = \ltrim($match[1], '\\');
                $segments = \explode('\\', $fqcn);
                $alias = $match[2] ?? $segments[\count($segments) - 1];

                self::assertIsInt(
                    \preg_match_all(
                        '~(?<![A-Za-z0-9_\\\\\x80-\xff])'
                        . \preg_quote($alias, '~')
                        . '((?:\\\\[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)+)~i',
                        $source,
                        $references,
                    ),
                );

                foreach ($references[1] as $suffix) {
                    $expanded .= "\n" . $fqcn . $suffix;
                }
            }
        }

        return $expanded;
    }

    /**
     * @return list<string>
     */
    private static function kernelOpsSourceFiles(): array
    {
        $opsRoot = self::kernelRoot() . '/src/Ops';

        self::assertDirectoryExists($opsRoot);

        $files = self::phpFiles($opsRoot);
        $files[] = self::kernelRoot() . '/src/Provider/KernelServiceFactory.php';
        $files = \array_values(\array_unique($files));

        \sort($files, \SORT_STRING);

        return $files;
    }

    /**
     * @return list<string>
     */
    private static function phpFiles(string $root): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $root,
                \FilesystemIterator::SKIP_DOTS,
            ),
            \RecursiveIteratorIterator::LEAVES_ONLY,
        );

        foreach ($iterator as $fileInfo) {
            if (!$fileInfo instanceof \SplFileInfo || !$fileInfo->isFile()) {
                continue;
            }

            if ($fileInfo->getExtension() !== 'php') {
                continue;
            }

            $files[] = \str_replace('\\', '/', $fileInfo->getPathname());
        }

        \sort($files, \SORT_STRING);

        return $files;
    }

    private static function phpWithoutComments(string $source): string
    {
        $tokens = \token_get_all($source);
        $out = '';

        foreach ($tokens as $token) {
            if (\is_string($token)) {
                $out .= $token;

                continue;
            }

            if ($token[0] === \T_COMMENT || $token[0] === \T_DOC_COMMENT) {
                $out .= ' ';

                continue;
            }

            $out .= $token[1];
        }

        return $out;
    }

    private static function phpCodeWithoutCommentsAndStrings(string $source): string
    {
        $tokens = \token_get_all($source);
        $out = '';

        foreach ($tokens as $token) {
            if (\is_string($token)) {
                $out .= $token;

                continue;
            }

            if (
                $token[0] === \T_COMMENT
                || $token[0] === \T_DOC_COMMENT
                || $token[0] === \T_CONSTANT_ENCAPSED_STRING
                || $token[0] === \T_ENCAPSED_AND_WHITESPACE
            ) {
                $out .= ' ';

                continue;
            }

            $out .= $token[1];
        }

        return $out;
    }

    private static function kernelRoot(): string
    {
        $root = \realpath(__DIR__ . '/../..');

        self::assertIsString($root);

        return \str_replace('\\', '/', $root);
    }

    private static function relativeToKernelRoot(string $file): string
    {
        $root = self::kernelRoot();
        $file = \str_replace('\\', '/', $file);

        if (\str_starts_with($file, $root . '/')) {
            return \substr($file, \strlen($root) + 1);
        }

        return $file;
    }
}
