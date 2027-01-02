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

namespace Coretsia\Contracts\Tests\Contract;

use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

final class CommandAvailabilityContextInterfaceShapeContractTest extends TestCase
{
    public function testOnlyReadOnlyAvailabilityAccessorsAreExposed(): void
    {
        $interface = new ReflectionClass(CommandAvailabilityContextInterface::class);

        self::assertTrue($interface->isInterface());
        self::assertSame([], $interface->getInterfaceNames());
        self::assertSame([], $interface->getProperties());
        self::assertSame([], $interface->getConstants());
        self::assertSame(
            ['projectTargets', 'originForService'],
            \array_map(
                static fn (ReflectionMethod $method): string => $method->getName(),
                $interface->getMethods(),
            ),
        );

        $projectTargets = $interface->getMethod('projectTargets');
        self::assertAccessor($projectTargets, false);
        self::assertSame(0, $projectTargets->getNumberOfParameters());

        $origin = $interface->getMethod('originForService');
        self::assertAccessor($origin, true);
        self::assertSame(1, $origin->getNumberOfParameters());
        self::assertSame(1, $origin->getNumberOfRequiredParameters());

        $serviceId = $origin->getParameters()[0];
        self::assertSame('serviceId', $serviceId->getName());
        self::assertFalse($serviceId->isPassedByReference());
        self::assertFalse($serviceId->isVariadic());
        self::assertFalse($serviceId->isDefaultValueAvailable());

        $type = $serviceId->getType();
        self::assertInstanceOf(ReflectionNamedType::class, $type);
        self::assertTrue($type->isBuiltin());
        self::assertSame('string', $type->getName());
        self::assertFalse($type->allowsNull());
    }

    public function testDocumentationCementsCanonicalMembershipAndTrustedOriginShape(): void
    {
        $projectTargets = self::methodDocumentation('projectTargets');
        self::assertStringContainsString('@return non-empty-list<string>', $projectTargets);
        self::assertStringContainsString('mandatory Console source host (console)', $projectTargets);
        self::assertStringContainsString('canonical, unique, and sorted in byte order', $projectTargets);
        self::assertStringContainsString(
            'Membership MUST remain independent of successful non-Console module plan resolution.',
            $projectTargets,
        );

        $origin = self::methodDocumentation('originForService');
        self::assertStringContainsString(
            "@return array{ kind: 'native'|'contribution'|'project-contribution'|'application', "
            . 'moduleId: string|null, providerClass: string, enabledTargets: list<string> }|null',
            $origin,
        );
        self::assertStringContainsString('trusted origin of the given service, or null if absent', $origin);
        self::assertStringContainsString(
            'project-contribution: an admitted installed-project Console provider declaration, '
            . 'independent of runtime-module enablement',
            $origin,
        );
        self::assertStringContainsString(
            'moduleId MUST contain a validated canonical module ID for module origins and MUST be null only '
            . 'for application-owned origins.',
            $origin,
        );
        self::assertStringContainsString(
            'providerClass identifies the actual canonical provider registration internally and MUST NOT be '
            . 'exposed in public command output.',
            $origin,
        );
        self::assertStringContainsString(
            'actual owner-enabled target set, normalized to canonical tokens in byte order without duplicates',
            $origin,
        );
        self::assertStringContainsString(
            'A project-contribution origin MUST retain its owner module ID and actual enabledTargets, '
            . 'which may be empty.',
            $origin,
        );
        self::assertStringContainsString(
            'Its presence MUST NOT be interpreted as runtime-module enablement.',
            $origin,
        );
        self::assertStringContainsString(
            "For application origins, enabledTargets MUST be exactly ['console']",
            $origin,
        );
        self::assertStringContainsString(
            'A catalog registration without a trusted origin MUST fail validation.',
            $origin,
        );
        self::assertStringContainsString('Absence MUST NOT be treated as general command availability.', $origin);
    }

    public function testAvailabilityPortDoesNotDependOnKernelOrPlatformTypes(): void
    {
        $interface = new ReflectionClass(CommandAvailabilityContextInterface::class);
        $path = $interface->getFileName();
        self::assertIsString($path);

        $source = \file_get_contents($path);
        self::assertIsString($source);
        self::assertStringNotContainsString('Coretsia\\Kernel\\', $source);
        self::assertStringNotContainsString('Coretsia\\Platform\\', $source);

        $documentation = $interface->getDocComment();
        self::assertIsString($documentation);
        self::assertStringContainsString('Read-only port', $documentation);
        self::assertStringContainsString('trusted', $documentation);
        self::assertStringContainsString('mutable registration', $documentation);
        self::assertStringContainsString('No provider', $documentation);
        self::assertStringContainsString('instances, containers, configuration repositories', $documentation);
    }

    private static function assertAccessor(ReflectionMethod $method, bool $allowsNull): void
    {
        self::assertTrue($method->isPublic());
        self::assertFalse($method->isStatic());
        self::assertFalse($method->returnsReference());

        $type = $method->getReturnType();
        self::assertInstanceOf(ReflectionNamedType::class, $type);
        self::assertTrue($type->isBuiltin());
        self::assertSame('array', $type->getName());
        self::assertSame($allowsNull, $type->allowsNull());
    }

    private static function methodDocumentation(string $name): string
    {
        $documentation = new ReflectionMethod(CommandAvailabilityContextInterface::class, $name)->getDocComment();
        self::assertIsString($documentation);

        $documentation = \preg_replace('/^\s*\*\s?/m', '', $documentation);
        self::assertIsString($documentation);
        $documentation = \preg_replace('/\s+/', ' ', $documentation);
        self::assertIsString($documentation);

        return $documentation;
    }
}
