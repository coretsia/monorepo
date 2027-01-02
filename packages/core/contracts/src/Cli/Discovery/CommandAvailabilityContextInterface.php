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

namespace Coretsia\Contracts\Cli\Discovery;

/**
 * Read-only port for authoritative command availability input.
 *
 * Implementations expose already-resolved composition membership and trusted
 * service origins. This contract does not discover commands, determine
 * runtime readiness, resolve modules, or calculate command availability.
 *
 * Implementations MUST NOT perform output, environment reads, filesystem
 * scans, mutable registration, or implicit fallback resolution. No provider
 * instances, containers, configuration repositories, source snapshots,
 * complete module plans, or implementation-specific types are exposed.
 */
interface CommandAvailabilityContextInterface
{
    /**
     * Returns the complete effective project composition membership,
     * including the mandatory Console source host (console).
     *
     * Target tokens MUST be canonical, unique, and sorted in byte order.
     * Membership MUST remain independent of successful non-Console module
     * plan resolution. Membership alone does not imply runtime readiness,
     * successful configuration validation, or owner-module enablement.
     *
     * @return non-empty-list<string>
     */
    public function projectTargets(): array;

    /**
     * Returns the trusted origin of the given service, or null if absent.
     *
     * Origin kinds:
     *
     * - native: a local runtime module provider;
     * - contribution: an admitted enabled Console provider declaration;
     * - project-contribution: an admitted installed-project Console provider
     *   declaration, independent of runtime-module enablement;
     * - application: an application-owned provider.
     *
     * moduleId MUST contain a validated canonical module ID for module
     * origins and MUST be null only for application-owned origins.
     * providerClass identifies the actual canonical provider registration
     * internally and MUST NOT be exposed in public command output.
     *
     * For module origins, enabledTargets MUST contain the actual owner-enabled
     * target set, normalized to canonical tokens in byte order without
     * duplicates, not the command's static scope or calculated availability.
     * A project-contribution origin MUST retain its owner module ID and actual
     * enabledTargets, which may be empty. Its presence MUST NOT be interpreted
     * as runtime-module enablement.
     *
     * For application origins, enabledTargets MUST be exactly ['console'],
     * identifying the actual application-provider composition target, not
     * module enablement or destination-target applicability.
     *
     * A catalog registration without a trusted origin MUST fail validation.
     * Absence MUST NOT be treated as general command availability.
     *
     * @return array{
     *     kind: 'native'|'contribution'|'project-contribution'|'application',
     *     moduleId: string|null,
     *     providerClass: string,
     *     enabledTargets: list<string>
     * }|null
     */
    public function originForService(string $serviceId): ?array;
}
