<!--
  Coretsia Framework (Monorepo)

  Project: Coretsia Framework (Monorepo)
  Authors: Vladyslav Mudrichenko and contributors
  Copyright (c) 2026 Vladyslav Mudrichenko

  SPDX-FileCopyrightText: 2026 Vladyslav Mudrichenko
  SPDX-License-Identifier: Apache-2.0

  For contributors list, see git history.
  See LICENSE and NOTICE in the project root for full license information.
-->

# Releasing (GitHub Release + Packagist)

This guide defines the canonical (single-choice) release procedure for the Coretsia monorepo during the current development release line.

## Invariants (MUST)

### Version source of truth

- The monorepo git tag is the single source of truth for released code and documentation versions.
- Tags MUST use semantic versioning format: `vMAJOR.MINOR.PATCH` (example: `v1.2.3`).
- Independent package or documentation release versions MUST NOT be used.

### Release version selection (MUST)

The maintainer MUST determine whether the monorepo change set is eligible for a production release before selecting the release version.

Documentation-only changes MUST NOT justify creating a production release tag. Such changes are synchronized through normal split repository main publication.

The release version MUST be selected based on the complete monorepo change set since the previous released tag, not on individual package changes or implementation size.

- PATCH releases (`v0.MINOR.PATCH`) MUST be limited to fixes for previously released functionality, including defects, regressions, security fixes, and compatible documentation, test, or tooling corrections. Compatible documentation corrections MAY be included within an eligible production release but MUST NOT independently justify creating a release.
- PATCH releases MUST NOT introduce new publishable packages, runtime modules, public APIs, contracts, configuration surfaces, or runtime capabilities.
- PATCH releases MUST NOT intentionally introduce breaking changes to existing public behavior or contracts.
- MINOR releases (`v0.MINOR.0`) MUST be used when introducing new publishable packages, runtime modules, public APIs, contracts, configuration surfaces, or runtime capabilities.
- During the `0.x` development line, intentional breaking changes to development-surface behavior, contracts, or architectural invariants MUST require a MINOR release.
- When a release contains both PATCH-level and MINOR-level changes, the MINOR version bump MUST take precedence.
- After `v1.0.0`, backward-compatible new functionality MUST use MINOR, while breaking changes to stable public APIs MUST use MAJOR.
- Upgrade-relevant changes MUST be documented in `UPGRADE.md`. Changes affecting runtime behavior, shapes, invariants, determinism, or boundaries MUST also be reflected in `docs/ssot/**`.

Examples:

- `v0.12.0 -> v0.12.1` — fixes to existing functionality without new public capabilities or intentional breaking changes.
- `v0.12.0 -> v0.13.0` — introduction of the `coretsia/platform-http` package and its HTTP runtime capabilities.

The selected version MUST apply to the entire monorepo, all published split packages, and the derived documentation repository. Independent package or documentation version selection is forbidden.

### Release notes source

- Release notes source is human-maintained `CHANGELOG.md`.
- `CHANGELOG.md` MUST contain a section header exactly:
  - `## vMAJOR.MINOR.PATCH`
- The release notes body is the content under that header until the next `## ...` header.

### Publishing policy

- Publishing MUST be source-only:
  - no built binaries
  - no generated artifacts attached to GitHub Releases
- The monorepo source-only GitHub Release is created from the tag by the independent release workflow.
- The shared split publication workflow synchronizes Composer package repositories and `coretsia/docs` on monorepo `main` pushes.
- Monorepo release-tag pushes propagate the same immutable release tag to all selected package split repositories and the documentation repository.
- Main synchronization MUST NOT be treated as a production release.
- Documentation does not have independent GitHub Releases or Packagist publication.
- Packagist package updates are automatic via GitHub integration after the package has been submitted once.
- The first Packagist package submission is a one-time bootstrap action per public split repository.

The canonical split publication contract, including documentation projection, repository mapping, and tag propagation, is defined in the [Packaging strategy](../architecture/PACKAGING.md#127-documentation-split-publishing-must).

## Packagist policy (MUST)

Packagist publish target is split repositories (one package → one repo), not the monorepo root.

Canonical packaging law:

- [Packaging strategy](../architecture/PACKAGING.md)

For each allowlisted public split repository resolved by the deterministic split plan and submitted to Packagist:

- The split repository MUST be connected in Packagist using GitHub integration.
- Packagist auto-update on tag push MUST be enabled.
- A normal release MUST NOT require pressing “Update” manually in the Packagist UI.

Canonical mechanism for submitted public split repositories:

```text
push monorepo tag vMAJOR.MINOR.PATCH
  -> split-publish.yml pushes the same tag to each allowlisted split repository
  -> Packagist GitHub integration updates the package
```

## Status

- GitHub Release automation for this monorepo is implemented by `.github/workflows/release.yml`.
- Split publishing automation is implemented by `.github/workflows/split-publish.yml`.
- Packagist auto-update is a policy requirement for submitted public split repositories.
- Publication evidence is recorded in release notes or repository publication verification records.

## Preconditions (MUST)

Before cutting a release, ensure these files exist in the repo root:

- `CHANGELOG.md`
- `UPGRADE.md`
- `CONTRIBUTING.md`
- `.github/workflows/release.yml`
- `.github/workflows/split-publish.yml`
- `.github/scripts/split-plan.php`
- `.github/scripts/split-plan.schema.md`
- `.github/scripts/split-docs.sh`
- `docs/README.md`
- `LICENSE`
- `NOTICE`
- `SECURITY.md`

## Release-line bump policy (MUST)

The release-line tooling SSoT is:

```text
tools/release/release-line.json
```

This file contains:

- `schemaVersion` — schema version of the release-line file;
- `currentMinor` — active release minor, for example `0.4`;
- `devVersion` — monorepo workspace dev version, for example `0.4.x-dev`;
- `publicConstraint` — public internal package constraint, for example `^0.4.0`.

`schemaVersion` is not the package release version.

`schemaVersion` MUST NOT be changed for normal patch or minor releases.

### Patch releases

Patch releases MUST NOT change:

```text
tools/release/release-line.json
```

Example:

```text
v0.4.0 -> v0.4.1
```

The release-line remains:

```json
{
  "currentMinor": "0.4",
  "devVersion": "0.4.x-dev",
  "publicConstraint": "^0.4.0"
}
```

### Minor release-line bumps

Minor release-line bumps MUST update only release-line values:

- `currentMinor`
- `devVersion`
- `publicConstraint`

Example:

```text
0.4 -> 0.5
```

Expected values:

```json
{
  "schemaVersion": "coretsia.releaseLine.v1",
  "currentMinor": "0.5",
  "devVersion": "0.5.x-dev",
  "publicConstraint": "^0.5.0"
}
```

After changing release-line values, run:

```bash
composer sync:repos
composer release-line:workspace:sync
composer release-line:public-constraints:sync
composer arch:installation-catalog:generate
composer sync:check
composer release-line:workspace:check
composer release-line:public-constraints:check
composer arch:installation-catalog:check
composer package-publish-safety:gate
```

These commands synchronize and verify:

- managed Composer path repository `options.versions`;
- root workspace internal `coretsia/*` `require-dev` constraints;
- package `composer.json` internal `coretsia/*` public constraints;
- consumer installation catalog release-line metadata;
- Packagist-safe metadata for split-publish allowlisted packages.

## Canonical procedure (MUST)

All commands are run from the repo root.

### 1) Prepare the release notes (CHANGELOG)

1. Add a new section to `CHANGELOG.md`:

   - Header: `## vMAJOR.MINOR.PATCH`
   - Content: human-written bullets grouped by area (kernel / tooling / docs / etc.)

2. If the release contains upgrade-relevant changes, update `UPGRADE.md`.

### 2) Commit

Commit the changelog and any related changes:

```bash
git add CHANGELOG.md UPGRADE.md
git commit -m "[vMAJOR.MINOR.PATCH] chore(release): prepare release notes"
```

### 3) Preflight release tag checks

Set the release tag and run all checks before creating or pushing the tag:

```bash
TAG=vMAJOR.MINOR.PATCH
RELEASE_NOTES_FILE="$(mktemp)"
trap 'rm -f "${RELEASE_NOTES_FILE}"' EXIT

git switch main
git pull --ff-only

if ! [[ "${TAG}" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
  echo "Invalid tag format: ${TAG}" >&2
  exit 1
fi

if [[ -n "$(git status --short)" ]]; then
  echo "Working tree is not clean" >&2
  git status --short >&2
  exit 1
fi

if [ "$(git rev-parse HEAD)" != "$(git rev-parse origin/main)" ]; then
  echo "Local main is not at origin/main HEAD" >&2
  echo "Local:  $(git rev-parse HEAD)" >&2
  echo "Origin: $(git rev-parse origin/main)" >&2
  exit 1
fi

if git rev-parse -q --verify "refs/tags/${TAG}" >/dev/null; then
  echo "Local tag already exists: ${TAG}" >&2
  exit 1
fi

if git ls-remote --exit-code --tags origin "refs/tags/${TAG}" >/dev/null 2>&1; then
  echo "Remote tag already exists: ${TAG}" >&2
  exit 1
fi

test -f CHANGELOG.md

awk -v tag="${TAG}" '
  BEGIN { inside=0; found=0 }
  $0 ~ "^##[[:space:]]+" tag "([[:space:]]|$)" { inside=1; found=1; next }
  $0 ~ "^##[[:space:]]+" && inside==1 { exit }
  inside==1 { print }
  END { if (found==0) exit 2 }
' CHANGELOG.md > "${RELEASE_NOTES_FILE}" || {
  echo "Missing CHANGELOG section for ${TAG}" >&2
  echo "Expected heading: ## ${TAG}" >&2
  exit 1
}

if [[ ! -s "${RELEASE_NOTES_FILE}" ]]; then
  echo "Empty release notes for ${TAG} in CHANGELOG.md" >&2
  exit 1
fi

composer ci
```

### 4) Create the tag

Create an annotated tag where the message equals the tag:

```bash
git tag -a "${TAG}" -m "${TAG}"
```

### 5) Push the tag

```bash
git push origin "${TAG}"
```

### 6) Automation outcome

After the monorepo tag is pushed, two independent GitHub Actions workflows run.

The monorepo release workflow `.github/workflows/release.yml`:

- validates the tag format;
- validates required files;
- extracts notes from `CHANGELOG.md`;
- creates a GitHub Release for the monorepo tag (source-only).

The split publication workflow `.github/workflows/split-publish.yml`:

- validates the release tag and its monorepo source;
- resolves the allowlisted Composer package publication targets;
- includes the documentation publication target `coretsia/docs`;
- derives the package subtree commits and the documentation projection from the selected monorepo source commit;
- synchronizes the split repository main branches;
- publishes the same immutable release tag to every selected split repository.

The publication flow is:

```text
monorepo tag vMAJOR.MINOR.PATCH
  -> release.yml creates the source-only monorepo GitHub Release
  -> split-publish.yml publishes main and the same release tag to:
       -> allowlisted package split repositories
            -> Packagist GitHub integration updates the packages
       -> coretsia/docs
            -> versioned documentation from the corresponding release source
```

Packagist watches submitted package split repositories, not the monorepo or the documentation repository.

Documentation-only monorepo `main` pushes synchronize the documentation through the same split publication workflow without creating production release tags.

A production release tag remains mandatory for released documentation even when the documentation projection has not changed since the preceding release.

For the detailed split publishing procedure, see:

- [Packagist split publishing guide](packagist-split-publishing-guide.md)

## Validation / dry-run mode (MUST)

The monorepo release workflow `.github/workflows/release.yml` supports manual validation via `workflow_dispatch`.

This validation is a dry-run: it MUST NOT create a GitHub Release, create release tags, invoke split publication, or modify remote repository refs.

Use this when:

- you want to verify tag formatting rules
- you want to confirm `CHANGELOG.md` contains the release notes section
- you want to confirm required files exist

Inputs:

- `tag`: `vMAJOR.MINOR.PATCH`

## Security & redaction (MUST)

- Workflow logs MUST NOT print secrets:
  - tokens, cookies, session ids, private keys, `.env` contents
- Diagnostics MAY include only safe tokens (e.g., tag string, file paths relative to repo root).
- No generated text must include timestamps/randomness.

## Troubleshooting

- Validation fails: missing `## vX.Y.Z` in CHANGELOG
  - Add the header and content, commit, and re-run validation.
- Release already exists for the tag
  - The workflow is idempotent: it will detect the existing release and exit successfully.
- Packagist did not update
  - Confirm the Packagist project is connected to GitHub and auto-update is enabled.
  - The canonical process forbids relying on manual “Update” for normal releases.
