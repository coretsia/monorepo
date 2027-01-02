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

namespace Coretsia\Platform\Cli\Tests\Contract;

use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Platform\Cli\Catalog\CommandAvailabilityResolver;
use Coretsia\Platform\Cli\Input\CommandInputValidator;
use Coretsia\Platform\Cli\Provider\CliServiceFactory;
use PHPUnit\Framework\TestCase;

final class CliDoesNotReferenceKernelCompileInternalsContractTest extends TestCase
{
    private const array FORBIDDEN_INTERNALS = [
        'ModulePlanResolver',
        'ModuleGraphResolver',
        'ModuleResolution',
        'ModuleResolutionOrchestrator',
        'ContainerProviderPlan',
        'ContainerProviderPlanResolver',
        'ConsoleCommandAvailabilityContext',
        'ManifestReaderInterface',
        'ComposerManifestReader',
        'ComposerInstalledMetadataProvider',
        'ArtifactCompiler',
        'FingerprintCalculator',
        'CacheVerifier',
        'ArtifactGenerationLocator',
        'ArtifactGenerationPublisher',
        'ArtifactGenerationValidator',
        'ArtifactPathResolver',
        'PhpArtifactReader',
        'ArtifactRuntimeBooter',
        'ArtifactRuntimeInput',
    ];

    /** @var array<string, string> */
    private const array FORBIDDEN_COMPOSITION_PATTERNS = [
        'concrete Kernel composition or compilation dependency' =>
            '~Coretsia\\\\+Kernel\\\\+(?:Artifacts|Container|Config|DependencySync)(?:\\\\|\b)~i',
        'concrete Kernel module-resolution dependency' =>
            '~Coretsia\\\\+Kernel\\\\+Module\\\\++(?!ModulePlan\b(?!\\\\))~i',
        'direct Composer dependency' => '~(?<![A-Za-z0-9_])Composer\\\\+~i',
    ];

    public function testCliSourceCannotImportOrReferenceKernelCompileInternals(): void
    {
        $root = \dirname(__DIR__, 2) . '/src';
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
        $checked = 0;
        $sawKernelOpsPort = false;
        $sawAvailabilityPort = false;
        $sawHostInput = false;
        $sawHostBooter = false;

        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            ++$checked;
            $path = $file->getPathname();
            $relative = \str_replace('\\', '/', \substr($path, \strlen($root) + 1));
            $code = self::withExpandedCompositionReferences(self::codeWithoutComments($path));
            foreach (self::FORBIDDEN_INTERNALS as $name) {
                self::assertSame(
                    0,
                    \preg_match('~(?<![A-Za-z0-9_])' . \preg_quote($name, '~') . '(?![A-Za-z0-9_])~i', $code),
                    $relative . ': ' . $name,
                );
            }
            self::assertStringNotContainsString('Coretsia\\Kernel\\Ops\\KernelOpsFacade', $code, $relative);
            if (\str_contains($code, KernelOpsInterface::class)) {
                $sawKernelOpsPort = true;
            }

            if (\str_contains($code, CommandAvailabilityContextInterface::class)) {
                $sawAvailabilityPort = true;
            }

            foreach (self::FORBIDDEN_COMPOSITION_PATTERNS as $reason => $pattern) {
                self::assertSame(0, \preg_match($pattern, $code), $relative . ': ' . $reason);
            }

            $allowedHost = $relative === 'Bootstrap/CliHostBootstrap.php';
            foreach (['KernelOpsHostInput', 'KernelOpsHostBooter'] as $name) {
                if (\str_contains($code, $name)) {
                    self::assertTrue($allowedHost, $relative . ': ' . $name);
                    if ($name === 'KernelOpsHostInput') {
                        $sawHostInput = true;
                    } else {
                        $sawHostBooter = true;
                    }
                }
            }
            if (!$allowedHost) {
                self::assertSame(
                    0,
                    \preg_match('~Coretsia\\\\Kernel\\\\Ops(?:\\\\|\b)~', $code),
                    $relative . ': concrete Kernel Ops dependency',
                );
            } else {
                self::assertSame(
                    0,
                    \preg_match('~Coretsia\\\\Kernel\\\\Ops(?!\\\\KernelOpsHost(?:Input|Booter)\b(?!\\\\))~', $code),
                    $relative . ': unexpected Kernel Ops type',
                );
            }
            // CLI may present safe Kernel-owned OpsResult generation metadata,
            // but must never open Kernel artifact/manifest/config files itself.
            foreach (
                [
                    'file_get_contents',
                    'readfile',
                    'parse_ini_file',
                    'scandir',
                    'glob',
                    'fopen',
                    'SplFileObject',
                    'DirectoryIterator',
                    'opendir',
                    'RecursiveDirectoryIterator',
                    'ArtifactPathResolver',
                ] as $forbiddenIo
            ) {
                self::assertSame(
                    0,
                    \preg_match('~(?<![A-Za-z0-9_])' . \preg_quote($forbiddenIo, '~') . '(?![A-Za-z0-9_])~', $code),
                    $relative . ': ' . $forbiddenIo,
                );
            }
            self::assertSame(
                0,
                \preg_match(
                    '~[\x27\x22](?:[^\x27\x22]*[/\\\\])?(?:current|config\.php|container\.php|manifest\.php)[\x27\x22]~',
                    $code,
                ),
                $relative,
            );
        }
        self::assertGreaterThan(0, $checked);
        self::assertTrue($sawKernelOpsPort);
        self::assertTrue($sawAvailabilityPort);
        self::assertTrue($sawHostInput);
        self::assertTrue($sawHostBooter);
    }

    public function testAvailabilityConsumersRequireTheContractsPort(): void
    {
        foreach (
            [
                [CommandAvailabilityResolver::class, '__construct'],
                [CommandInputValidator::class, '__construct'],
                [CliServiceFactory::class, 'commandAvailabilityResolver'],
                [CliServiceFactory::class, 'commandInputValidator'],
            ] as [$class, $method]
        ) {
            $parameters = new \ReflectionMethod($class, $method)->getParameters();

            self::assertCount(1, $parameters);

            $type = $parameters[0]->getType();

            self::assertInstanceOf(\ReflectionNamedType::class, $type);
            self::assertSame(CommandAvailabilityContextInterface::class, $type->getName());
            self::assertFalse($type->allowsNull());
            self::assertFalse($parameters[0]->isOptional());
        }
    }

    public function testCompositionDependencyPatternsRejectAliasedAndGroupedReferences(): void
    {
        $forbidden = [
            'use Coretsia\\Kernel as Kernel; Kernel\\DependencySync\\ProjectDependencySync::class;',
            'use Coretsia\\Kernel\\{DependencySync\\ProjectDependencySync};',
            'use Coretsia\\{Kernel\\DependencySync\\ProjectDependencySync};',
            'use Coretsia as Framework; Framework\\Kernel\\Container\\Provider\\ContainerProviderPlanResolver::class;',
            'use Coretsia\\Kernel\\Module as Modules; Modules\\ModuleResolutionOrchestrator::class;',
            'use Composer as Runtime; Runtime\\InstalledVersions::class;',
            \str_replace('\\', '\\\\', 'Coretsia\\Kernel\\DependencySync\\ProjectDependencySync'),
        ];

        $allowed = [
            'use ' . CommandAvailabilityContextInterface::class . ';',
            'use Coretsia\\Kernel\\Module\\ModulePlan;',
            'use Coretsia\\Kernel\\Module as Modules; Modules\\ModulePlan::class;',
            'use Coretsia\\Kernel\\Module\\{ModulePlan};',
        ];

        foreach ($forbidden as $source) {
            $code = self::withExpandedCompositionReferences($source);

            self::assertTrue(
                \array_any(
                    self::FORBIDDEN_COMPOSITION_PATTERNS,
                    static fn (string $pattern): bool => \preg_match($pattern, $code) === 1,
                ),
                $source,
            );
        }

        foreach ($allowed as $source) {
            $code = self::withExpandedCompositionReferences($source);

            foreach (self::FORBIDDEN_COMPOSITION_PATTERNS as $pattern) {
                self::assertSame(0, \preg_match($pattern, $code), $source);
            }
        }
    }

    private static function withExpandedCompositionReferences(string $source): string
    {
        $source = \preg_replace_callback(
            '~\buse\s+(\\\\?(?:Coretsia|Composer)(?:\\\\[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)*\\\\)'
            . '\s*\{([^{};]+)}\s*;~i',
            static function (array $group): string {
                $imports = [];

                foreach (\explode(',', $group[2]) as $member) {
                    $member = \preg_replace('/^(?:function|const)\s+/i', '', \trim($member));

                    self::assertIsString($member);

                    if ($member !== '') {
                        $imports[] = 'use ' . $group[1] . $member . ';';
                    }
                }

                return \implode("\n", $imports);
            },
            $source,
        );

        self::assertIsString($source);
        self::assertIsInt(
            \preg_match_all('~\buse\s+([^{};]+);~i', $source, $imports),
        );

        $expanded = $source;

        foreach ($imports[1] as $importList) {
            foreach (\explode(',', $importList) as $import) {
                $matched = \preg_match(
                    '~^\s*(\\\\?(?:Coretsia|Composer)(?:\\\\[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)*)'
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

    private static function codeWithoutComments(string $path): string
    {
        $source = \file_get_contents($path);
        self::assertIsString($source);
        $code = '';
        foreach (\token_get_all($source) as $token) {
            if (\is_string($token)) {
                $code .= $token;
            } elseif (\in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $code .= ' ';
            } else {
                $code .= $token[1];
            }
        }
        return $code;
    }
}
