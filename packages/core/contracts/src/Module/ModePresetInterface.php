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

namespace Coretsia\Contracts\Module;

/**
 * Accessor for a loaded mode preset.
 *
 * Presets are format-neutral. This interface must not expose whether the source
 * was PHP, JSON, YAML, Composer metadata, or a generated artifact.
 */
interface ModePresetInterface
{
    public const int SCHEMA_VERSION = 1;

    public const string MICRO = 'micro';
    public const string EXPRESS = 'express';
    public const string HYBRID = 'hybrid';
    public const string ENTERPRISE = 'enterprise';

    public function schemaVersion(): int;

    /**
     * @return non-empty-string
     */
    public function name(): string;

    /**
     * @return non-empty-string|null
     */
    public function description(): ?string;

    /**
     * Common mandatory module roots.
     *
     * @return list<ModuleId>
     */
    public function required(): array;

    /**
     * Common selectable module roots.
     *
     * @return list<ModuleId>
     */
    public function modules(): array;

    /**
     * Selectable module roots by canonical target (api, console, web, worker).
     *
     * @return array<string, list<ModuleId>>
     */
    public function targetModules(): array;

    /**
     * Schema-owned policy knobs.
     *
     * @return array<string,mixed>
     */
    public function featureBundles(): array;

    /**
     * Deterministic JSON-like preset metadata.
     *
     * @return array<string,mixed>
     */
    public function metadata(): array;

    /**
     * Stable exported scalar/json-like shape with canonical module ID strings.
     *
     * @return array{
     *     schemaVersion: int,
     *     name: string,
     *     description: string|null,
     *     required: list<string>,
     *     modules: list<string>,
     *     targetModules: array<string, list<string>>,
     *     featureBundles: array<string, mixed>,
     *     metadata: array<string, mixed>
     * }
     */
    public function toArray(): array;
}
