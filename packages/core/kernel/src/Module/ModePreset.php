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

namespace Coretsia\Kernel\Module;

use Coretsia\Contracts\Module\ModePresetInterface;
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Kernel\Boot\AppTarget;

/**
 * Immutable Kernel-owned loaded mode preset value object.
 *
 * This class represents an already validated mode preset in deterministic
 * runtime form.
 *
 * It intentionally stores only schema/preset/module metadata. It must not store
 * or expose source file paths, application root, defaults path, overrides path,
 * filesystem handles, PHP objects, services, runtime wiring, or loader state.
 *
 * Source list order is not semantic. Module id sets are canonicalized and
 * exported in byte-order strcmp order.
 *
 * @internal Kernel preset loader/validator implementation. Cross-package code
 * should rely on ModePresetInterface.
 */
final readonly class ModePreset implements ModePresetInterface
{
    private const int MAX_PRESET_NAME_BYTES = 64;
    private const int MAX_JSON_DEPTH = 16;
    private const int MAX_JSON_MAP_KEYS = 256;
    private const int MAX_JSON_STRING_BYTES = 1024;
    private const int MAX_SAFE_DESCRIPTION_BYTES = 512;

    private const string SAFE_PRESET_NAME_CHARS = 'abcdefghijklmnopqrstuvwxyz0123456789-';

    /**
     * @var list<ModuleId>
     */
    private array $required;

    /**
     * @var list<ModuleId>
     */
    private array $modules;

    /**
     * @var array<string, list<ModuleId>>
     */
    private array $targetModules;

    /**
     * @var array<string, mixed>
     */
    private array $featureBundles;

    /**
     * @var array<string, mixed>
     */
    private array $metadata;

    /**
     * @param list<ModuleId> $required
     * @param list<ModuleId> $modules
     * @param array<string, list<ModuleId>> $targetModules
     * @param array<string, mixed> $featureBundles
     * @param array<string, mixed> $metadata
     */
    public function __construct(
        private int $schemaVersion,
        private string $name,
        private ?string $description,
        array $required,
        array $modules,
        array $targetModules,
        array $featureBundles = [],
        array $metadata = [],
    ) {
        if ($schemaVersion !== self::SCHEMA_VERSION) {
            throw new \InvalidArgumentException('mode-preset-schema-version-invalid');
        }

        if (!self::isSafePresetName($name)) {
            throw new \InvalidArgumentException('mode-preset-name-invalid');
        }

        if ($description !== null && !self::isSafeDescription($description)) {
            throw new \InvalidArgumentException('mode-preset-description-invalid');
        }

        $requiredSet = self::normalizeModuleIdSet($required, 'required');
        $modulesSet = self::normalizeModuleIdSet($modules, 'modules');

        self::assertDisjoint($requiredSet, $modulesSet, 'mode-preset-required-modules-overlap');

        $this->required = $requiredSet;
        $this->modules = $modulesSet;
        $this->targetModules = self::normalizeTargetModules($targetModules, $requiredSet, $modulesSet);
        $this->featureBundles = self::normalizeJsonLikeMap($featureBundles, 'featureBundles');
        $this->metadata = self::normalizeJsonLikeMap($metadata, 'metadata');
    }

    public function schemaVersion(): int
    {
        return $this->schemaVersion;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    /**
     * @return list<ModuleId>
     */
    public function required(): array
    {
        return $this->required;
    }

    /**
     * @return list<ModuleId>
     */
    public function modules(): array
    {
        return $this->modules;
    }

    /**
     * @return array<string, list<ModuleId>>
     */
    public function targetModules(): array
    {
        return $this->targetModules;
    }

    /**
     * @return array<string, mixed>
     */
    public function featureBundles(): array
    {
        return $this->featureBundles;
    }

    /**
     * @return array<string, mixed>
     */
    public function metadata(): array
    {
        return $this->metadata;
    }

    /**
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
    public function toArray(): array
    {
        $targetModules = [];

        foreach ($this->targetModules as $target => $moduleIds) {
            $targetModules[$target] = self::moduleIdsToStrings($moduleIds);
        }

        return [
            'schemaVersion' => $this->schemaVersion,
            'name' => $this->name,
            'description' => $this->description,
            'required' => self::moduleIdsToStrings($this->required),
            'modules' => self::moduleIdsToStrings($this->modules),
            'targetModules' => $targetModules,
            'featureBundles' => $this->featureBundles,
            'metadata' => $this->metadata,
        ];
    }

    /**
     * @param array<string, list<ModuleId>> $targetModules
     * @param list<ModuleId> $required
     * @param list<ModuleId> $modules
     *
     * @return array<string, list<ModuleId>>
     */
    private static function normalizeTargetModules(array $targetModules, array $required, array $modules): array
    {
        $targets = AppTarget::values();
        \sort($targets, \SORT_STRING);
        \ksort($targetModules, \SORT_STRING);

        if (\array_keys($targetModules) !== $targets) {
            throw new \InvalidArgumentException('mode-preset-targetModules-map-invalid');
        }

        $normalized = [];

        foreach ($targets as $target) {
            $targetSet = self::normalizeModuleIdSet($targetModules[$target], 'targetModules');

            self::assertDisjoint($required, $targetSet, 'mode-preset-required-target-modules-overlap');
            self::assertDisjoint($modules, $targetSet, 'mode-preset-modules-target-modules-overlap');

            $normalized[$target] = $targetSet;
        }

        return $normalized;
    }

    /**
     * @return list<ModuleId>
     */
    private static function normalizeModuleIdSet(mixed $moduleIds, string $field): array
    {
        if (!\is_array($moduleIds) || !\array_is_list($moduleIds)) {
            throw new \InvalidArgumentException('mode-preset-' . $field . '-module-ids-must-be-list');
        }
        $set = [];

        foreach ($moduleIds as $moduleId) {
            if (!$moduleId instanceof ModuleId) {
                throw new \InvalidArgumentException('mode-preset-' . $field . '-module-id-invalid');
            }

            $value = $moduleId->value();
            if (isset($set[$value])) {
                throw new \InvalidArgumentException('mode-preset-' . $field . '-module-id-duplicate');
            }
            $set[$value] = $moduleId;
        }

        \ksort($set, \SORT_STRING);

        return \array_values($set);
    }

    /**
     * @param list<ModuleId> $first
     * @param list<ModuleId> $second
     */
    private static function assertDisjoint(array $first, array $second, string $reason): void
    {
        $seen = [];

        foreach ($first as $moduleId) {
            $seen[$moduleId->value()] = true;
        }

        foreach ($second as $moduleId) {
            if (isset($seen[$moduleId->value()])) {
                throw new \InvalidArgumentException($reason);
            }
        }
    }

    /**
     * @param list<ModuleId> $moduleIds
     *
     * @return list<string>
     */
    private static function moduleIdsToStrings(array $moduleIds): array
    {
        $values = [];

        foreach ($moduleIds as $moduleId) {
            $values[] = $moduleId->value();
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $value
     *
     * @return array<string, mixed>
     */
    private static function normalizeJsonLikeMap(array $value, string $field): array
    {
        if ($value === []) {
            return [];
        }

        if (\array_is_list($value)) {
            throw new \InvalidArgumentException('mode-preset-' . $field . '-map-required');
        }

        return self::normalizeJsonLikeArray($value, 0, $field);
    }

    /**
     * @param array<mixed> $value
     *
     * @return array<mixed>
     */
    private static function normalizeJsonLikeArray(array $value, int $depth, string $field): array
    {
        if ($depth > self::MAX_JSON_DEPTH) {
            throw new \InvalidArgumentException('mode-preset-' . $field . '-depth-exceeded');
        }

        if (\count($value) > self::MAX_JSON_MAP_KEYS) {
            throw new \InvalidArgumentException('mode-preset-' . $field . '-too-many-keys');
        }

        if (\array_is_list($value)) {
            $normalized = [];

            foreach ($value as $item) {
                $normalized[] = self::normalizeJsonLikeValue($item, $depth + 1, $field);
            }

            return $normalized;
        }

        $normalized = [];

        foreach ($value as $key => $item) {
            if (
                !\is_string($key)
                || $key === ''
                || !self::hasNoControlCharacters($key)
                || self::isPathLikeString($key)
            ) {
                throw new \InvalidArgumentException('mode-preset-' . $field . '-map-key-invalid');
            }

            $normalized[$key] = self::normalizeJsonLikeValue($item, $depth + 1, $field);
        }

        \ksort($normalized, \SORT_STRING);

        return $normalized;
    }

    private static function normalizeJsonLikeValue(mixed $value, int $depth, string $field): mixed
    {
        if ($value === null || \is_bool($value) || \is_int($value)) {
            return $value;
        }

        if (\is_string($value)) {
            if (!self::isSafeJsonLikeString($value)) {
                throw new \InvalidArgumentException('mode-preset-' . $field . '-string-invalid');
            }

            return $value;
        }

        if (\is_array($value)) {
            return self::normalizeJsonLikeArray($value, $depth, $field);
        }

        throw new \InvalidArgumentException('mode-preset-' . $field . '-value-invalid');
    }

    private static function isSafePresetName(string $name): bool
    {
        if ($name === '') {
            return false;
        }

        if (\strlen($name) > self::MAX_PRESET_NAME_BYTES) {
            return false;
        }

        if (!self::isAsciiLowerAlpha($name[0])) {
            return false;
        }

        if (\str_contains($name, '..')) {
            return false;
        }

        return \strspn($name, self::SAFE_PRESET_NAME_CHARS) === \strlen($name);
    }

    private static function isSafeDescription(string $description): bool
    {
        if ($description === '') {
            return false;
        }

        if (\strlen($description) > self::MAX_SAFE_DESCRIPTION_BYTES) {
            return false;
        }

        if (!self::hasNoControlCharacters($description)) {
            return false;
        }

        return !self::isPathLikeString($description);
    }

    private static function isSafeJsonLikeString(string $value): bool
    {
        if (!self::hasNoControlCharacters($value)) {
            return false;
        }

        if (\strlen($value) > self::MAX_JSON_STRING_BYTES) {
            return false;
        }

        return !self::isPathLikeString($value);
    }

    private static function hasNoControlCharacters(string $value): bool
    {
        $length = \strlen($value);

        for ($i = 0; $i < $length; ++$i) {
            $ord = \ord($value[$i]);

            if ($ord < 32 || $ord === 127) {
                return false;
            }
        }

        return true;
    }

    private static function isPathLikeString(string $value): bool
    {
        if ($value === '') {
            return false;
        }

        if (\str_contains($value, "\0")) {
            return true;
        }

        if ($value[0] === '/' || $value[0] === '\\') {
            return true;
        }

        if (\str_contains($value, '\\')) {
            return true;
        }

        if (\str_contains($value, '://')) {
            return true;
        }

        if (\strlen($value) >= 2 && $value[1] === ':' && self::isAsciiAlpha($value[0])) {
            return true;
        }

        if (
            $value === '.'
            || $value === '..'
            || \str_starts_with($value, './')
            || \str_starts_with($value, '../')
            || \str_ends_with($value, '/.')
            || \str_ends_with($value, '/..')
        ) {
            return true;
        }

        if (\str_contains($value, '/./') || \str_contains($value, '/../')) {
            return true;
        }

        return false;
    }

    private static function isAsciiLowerAlpha(string $char): bool
    {
        return $char >= 'a' && $char <= 'z';
    }

    private static function isAsciiAlpha(string $char): bool
    {
        return ($char >= 'a' && $char <= 'z')
            || ($char >= 'A' && $char <= 'Z');
    }
}
