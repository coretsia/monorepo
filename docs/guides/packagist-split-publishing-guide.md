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

# Packagist Split Publishing Guide

This guide defines the operational rules for publishing Coretsia monorepo packages through split GitHub repositories and Packagist, and synchronizing the separate documentation repository through the same split publishing workflow.

## Scope

Package-specific rules apply to every publishable Composer product discovered under `packages/**` and selected by the package split-publish allowlist. The shared publication rules also apply to the documentation target `coretsia/docs`. The canonical documentation publication contract is defined in [PACKAGING.md](../architecture/PACKAGING.md#127-documentation-split-publishing-must).

Supported source shapes include:

```text
packages/framework/composer.json
packages/applications/skeleton/composer.json
packages/<layer>/<slug>/composer.json
```

Canonical identity rules:

- Composer package identity MUST be read from `composer.json.name`.
- Filesystem layout MUST NOT be used as the universal Composer-name derivation rule.
- Layered packages MAY use `<layer>/<slug>` metadata where required by layered-package tooling.
- Special distributions such as `coretsia/framework` and `coretsia/skeleton` MUST NOT require fake layer/slug identities.
- Split repository identity and source `pathPrefix` MUST come from the deterministic split plan.

Example:

```text
package path:   packages/core/contracts/
package_id:     core/contracts
composer name:  coretsia/core-contracts
split repo:     github.com/coretsia/core-contracts
```

Special distribution examples:

```text
package path:   packages/framework/
package_id:     coretsia/framework
composer name:  coretsia/framework
split repo:     github.com/coretsia/framework
```

```text
package path:   packages/applications/skeleton/
package_id:     coretsia/skeleton
composer name:  coretsia/skeleton
split repo:     github.com/coretsia/skeleton
```

Special distributions use their canonical Composer package names as split-publishing package identifiers. They do not use layered `<layer>/<slug>` package ids.

## Core rule

The monorepo is the source of truth.

Public Composer packages are published from split repositories.

Packagist watches each submitted package split repository, not the monorepo or the documentation repository.

```text
monorepo main/tag
  -> split-publish workflow
       -> allowlisted package split repositories main/tag
            -> Packagist GitHub integration
            -> Composer dev/stable package versions
       -> coretsia/docs main/tag
            -> current or release-tagged documentation
```

Documentation changes MUST be authored in the monorepo. The documentation repository is a read-only derived publication target.

## Automation model

Split publishing is implemented by:

```text
.github/workflows/split-publish.yml
```

Published split packages are selected through the explicit publish allowlist:

```text
.github/split-publish-packages.json
```

The allowlist is intentionally separate from package discovery.

`split-plan.php` discovers publishable Composer manifests under `packages/**`, including special distribution shapes, but only packages listed in `.github/split-publish-packages.json` are pushed to public split repositories.

This prevents unfinished or private packages from being published accidentally.

The publish allowlist source of truth is `.github/split-publish-packages.json`.

The file MUST use this shape:

```json
{
  "schemaVersion": "coretsia.splitPublishPackages.v1",
  "packages": [
    {
      "package_id": "<package_id>"
    }
  ]
}
```

`package_id` MUST match the stable package id emitted by the deterministic split plan.

`package_id` is a repository-internal publishing selector. Composer package identity remains owned by `composer.json.name`.

Example:

```json
{
  "schemaVersion": "coretsia.splitPublishPackages.v1",
  "packages": [
    {
      "package_id": "core/contracts"
    },
    {
      "package_id": "core/dto-attribute"
    },
    {
      "package_id": "devtools/internal-toolkit"
    }
  ]
}
```

The allowlist MUST NOT contain deploy-key secret names or any other authentication material.

Authentication is provided by the Coretsia split publisher GitHub App.

The workflow uses:

```text
vars.SPLIT_PUBLISH_APP_CLIENT_ID
secrets.SPLIT_PUBLISH_APP_PRIVATE_KEY
```

The workflow creates a short-lived GitHub App installation token for each target split repository and pushes over HTTPS.

Each allowlisted package MUST also exist in the deterministic split plan generated from the monorepo package tree.

For package targets, the workflow derives `pathPrefix`, split repository owner/name, Composer package name, and package metadata from the split plan. Layer/slug metadata is applicable only where the package actually uses layered-package identity. The allowlist stores only the package id.

The shared publication matrix contains the selected package targets (`kind: package`) and exactly one documentation target:

```text
kind:       docs
target_id:  docs
split_repo: coretsia/docs
```

Package targets use `git subtree split`. The documentation target uses `.github/scripts/split-docs.sh` to project committed, allowlisted documentation from the selected monorepo source commit and its history.

The documentation target MUST NOT be added to `.github/split-publish-packages.json` or the Composer package split plan. It has no Composer package identity and MUST NOT participate in Composer discovery, dependency constraint synchronization, or Packagist submission.

Both target kinds use the same GitHub App token creation, repository access verification, non-force push, bounded retry, and main/tag publication steps. The workflow succeeds only when all selected targets succeed.

The split publisher GitHub App MUST be installed on every selected split repository that can receive automated pushes.

The monorepo repository Actions allowlist MUST allow:

```text
actions/checkout@v6
actions/upload-artifact@v7
actions/create-github-app-token@v3
shivammathur/setup-php@v2
```

### Main branch sync

When a pull request is squash-merged into monorepo `main`:

```text
push to monorepo main
  -> split-publish.yml runs
  -> each allowlisted package subtree is split
  -> the documentation target projects the selected source commit
  -> GitHub App installation token is created for each target split repository
  -> each target split repository main branch is updated over HTTPS
  -> Packagist sees updated dev-main for each submitted package
```

Documentation-only changes are synchronized to `coretsia/docs` main by this same workflow. Main synchronization does not create a production release tag.

### Release tag sync

When a monorepo release tag is pushed, the monorepo release and split publication workflows run independently:

```text
push monorepo tag vMAJOR.MINOR.PATCH
  -> release.yml validates release invariants and creates the source-only GitHub Release
  -> split-publish.yml derives package splits and the documentation projection from the tagged source
       -> GitHub App installation token is created for each target split repository
       -> each target receives main and the same immutable release tag over HTTPS
       -> Packagist exposes the stable Composer version for each submitted package
       -> coretsia/docs exposes documentation at the corresponding monorepo release tag
```

The documentation target receives the release tag even when its projected content is unchanged. The tag references the projection of the exact monorepo release source commit.

Composer strips the leading `v` from SemVer tags, so Git tag `vMAJOR.MINOR.PATCH` becomes Composer version `MAJOR.MINOR.PATCH`.

## Version model

Version source of truth is the monorepo git tag:

```text
vMAJOR.MINOR.PATCH
```

Independent package and documentation versions are forbidden. Documentation inherits the monorepo release tag and does not use Composer dependency constraints. Documentation-only changes do not justify creating production release tags.

The monorepo development workspace resolves local package changes through Composer path repositories.

Workspace path repositories use generated `options.versions` values from:

```text
tools/release/release-line.json
```

For release line `0.4`, workspace package versions use:

```text
0.4.x-dev
```

Example workspace-local internal package constraint:

```json
"<composer-package-name>": "0.4.x-dev"
```

This is valid for monorepo-local development because the workspace uses path repositories with symlinks and generated path repository versions.

Public installation instructions MUST use stable tag constraints after the package is published.

Replace all angle-bracket placeholders before running the commands.

Template:

```bash
composer require <composer-package-name>:^MAJOR.MINOR
```

Published package dependencies MUST NOT use `dev-main` in public `require` or `require-dev` sections.

Published package dependencies MUST use the release-line public SemVer constraint generated from:

```text
tools/release/release-line.json
```

For release line `0.4`, internal public package dependencies use:

```json
"coretsia/<dependency-layer>-<dependency-slug>": "^0.4.0"
```

Package `composer.json` files MUST NOT contain a manual `version` field.

## One-time bootstrap for a new split package

A new package needs a one-time publishing bootstrap before it can be released through the normal automated flow.

For a new split-publish candidate, first resolve its canonical publishing identity through the deterministic split plan:

```text
package_id
pathPrefix
composer package name
split repository
```

Then perform:

1. Verify package identity with split-plan.
2. Create the public empty split repository resolved by the deterministic split plan.
3. Add the split repository to the Coretsia split publisher GitHub App selected repositories list.
4. Verify the GitHub App has Contents: Read and write for the selected split repository.
5. Ensure package composer metadata is Packagist-safe:
   - no package-local composer.json version field;
   - no internal coretsia/* dependency uses dev-main;
   - no internal coretsia/* dependency uses *;
   - no internal coretsia/* dependency uses @dev;
   - no internal coretsia/* dependency uses an exact SemVer pin;
   - internal coretsia/* dependencies use the release-line publicConstraint.
6. Run composer release-line:public-constraints:sync.
7. Run composer release-line:public-constraints:check.
8. Run composer package-publish-safety:gate.
9. Add the package to .github/split-publish-packages.json.
10. Merge the allowlist change to monorepo main.
11. Verify the split repository root contains package files and composer.json.
12. Submit the split repository URL to Packagist once.
13. Verify the Packagist package page points to the split repository and receives split repository updates.
14. Release through the canonical monorepo release procedure in docs/guides/releasing.md.

The publish allowlist entry MUST use this shape:

```json
{
  "package_id": "<package_id>"
}
```

Example:

```json
{
  "package_id": "core/dto-attribute"
}
```

Do not add a deploy key for the split repository.

Do not add a per-package Actions secret to the monorepo.

Do not add a separate per-package workflow job.

`.github/workflows/split-publish.yml` builds the package portion of its matrix from the allowlist and validates each allowlisted package against the deterministic split plan. The separate documentation target is added independently.

The split repository must contain `composer.json` at its root before submitting it to Packagist.

Do not submit an empty split repository to Packagist.

## One-time bootstrap for the documentation split

Before enabling documentation split publication:

1. Create the public empty repository `coretsia/docs`.
2. Add it to the Coretsia split publisher GitHub App selected repositories list.
3. Verify that the App has `Contents: Read and write` for this repository.

After the documentation publication changes are merged to monorepo `main`, verify that the shared workflow publishes the documentation target with the layout and root files defined in `docs/architecture/PACKAGING.md`.

Do not add a documentation entry to the package allowlist, create a Composer manifest, submit the repository to Packagist, or create a documentation-only release tag.

## GitHub App publisher policy

Split publishing MUST use the Coretsia split publisher GitHub App.

Per-package SSH deploy keys are not part of the canonical split publishing model.

The GitHub App must be configured with repository permission:

```text
Contents: Read and write
```

The GitHub App installation scope MUST be:

```text
Only selected repositories
```

Each public split repository that should receive automated split pushes MUST be selected in the GitHub App installation.

Examples:

```text
coretsia/core-contracts
coretsia/core-dto-attribute
coretsia/devtools-internal-toolkit
coretsia/docs
```

The monorepo stores the GitHub App authentication material once:

```text
coretsia/monorepo
  -> Settings
  -> Secrets and variables
  -> Actions
```

Required repository variable:

```text
SPLIT_PUBLISH_APP_CLIENT_ID
```

Required repository secret:

```text
SPLIT_PUBLISH_APP_PRIVATE_KEY
```

The private key must be generated from the GitHub App settings page.

Never commit GitHub App private keys.

Never store GitHub App private keys in package directories.

Never add package-specific deploy-key secrets for split publishing.

The workflow uses `actions/create-github-app-token@v3` to create a short-lived installation token for the selected split repository.

The installation token MUST be treated as an opaque secret value.

Workflows, scripts, documentation, and troubleshooting checks MUST NOT assume a fixed token length, fixed internal structure, absence of dots, or a specific opaque/JWT representation.

The token MAY be longer than older GitHub App installation tokens and MUST be passed through unchanged to Git/GitHub clients.

The workflow pushes split branches and tags over HTTPS.

Canonical push target shape:

```text
https://github.com/<split-owner>/<split-repository>.git
```

If the GitHub App is not installed on a split repository, token creation for that repository must fail.

This is intentional. Repository write access is controlled through the GitHub App selected repositories list.

## First release procedure for a new split package

Use this for the first public release of any newly allowlisted split package.

This procedure applies after the package publishing bootstrap is prepared on a feature branch:

1. The split repository exists.
2. The split repository is selected in the Coretsia split publisher GitHub App installation.
3. The GitHub App has Contents: Read and write for the selected split repository.
4. The monorepo has vars.SPLIT_PUBLISH_APP_CLIENT_ID.
5. The monorepo has secrets.SPLIT_PUBLISH_APP_PRIVATE_KEY.
6. The package is listed in `.github/split-publish-packages.json`.
7. The package is included in the target release notes according to `docs/guides/releasing.md`.

Input package identity:

```text
source path:   <pathPrefix>
package_id:    <package_id>
composer name: <composer-package-name>
split repo:    https://github.com/<split-owner>/<split-repository>
```

Example:

```text
packages/core/dto-attribute
package_id:    core/dto-attribute
composer name: coretsia/core-dto-attribute
split repo:    https://github.com/coretsia/core-dto-attribute
```

### 1. Merge the allowlist change

After `.github/split-publish-packages.json` is merged to monorepo `main`, verify that `split-publish.yml` ran successfully.

Expected split repository:

```text
https://github.com/<split-owner>/<split-repository>
```

Expected root files include at minimum:

```text
composer.json
README.md
LICENSE
NOTICE
```

Distribution-specific source content is package-owned:

- layered code packages normally publish `src/`;
- `coretsia/skeleton` publishes application-template files such as `config/`, `apps/`, and `.env.example`;
- `coretsia/framework` MUST publish only the files owned by the framework distribution contract;
- `tests/` SHOULD be present when the distribution owns publishable test coverage.

The split repository root MUST contain the contents of the source `pathPrefix` directly and MUST NOT contain `pathPrefix` itself as a nested directory.

Verify package name in root `composer.json`:

```json
{
  "name": "<composer-package-name>"
}
```

For the concrete package, replace placeholders with the canonical values emitted by the deterministic split plan.

If `split-publish.yml` fails while creating the GitHub App token, verify that the split repository is selected in the GitHub App installation.

### 2. Submit package to Packagist once

Submit this repository URL:

```text
https://github.com/<split-owner>/<split-repository>
```

Verify package name:

```text
<composer-package-name>
```

Verify that the Packagist package page points to the split repository and exposes the expected package metadata.

For a new package, stable versions appear only after the monorepo release tag is pushed and propagated to the split repository.

### 3. Run the canonical monorepo release procedure

Follow the canonical monorepo release procedure:

- [Releasing](releasing.md)

Do not duplicate release tag checks, changelog extraction, GitHub Release creation, or tag push commands in this guide.

Additional split-specific checks for first package publication:

1. Verify every newly submitted split repository is non-empty.
2. Verify each split repository root contains `composer.json`, `README.md`, `LICENSE`, and `NOTICE`.
3. Verify distribution-specific source content matches the package distribution contract.
4. Verify the split repository root contains the contents of its source `pathPrefix` directly, not the `pathPrefix` directory wrapper.
5. Verify the Packagist package page points to the split repository, not the monorepo.

Do not manually scan all allowlisted split repositories for tag availability before release.

Split tag immutability is enforced by `.github/workflows/split-publish.yml`; if a split repository already contains the release tag, the workflow must fail instead of overwriting it.

### 4. Verify split publication evidence

After the monorepo release workflow and split publishing workflow finish, verify:

1. release.yml passed.
2. split-publish.yml passed.
3. The split repository contains tag vMAJOR.MINOR.PATCH.
4. Packagist shows version MAJOR.MINOR.PATCH without the leading "v".
5. Packagist update happened without pressing manual "Update".
6. The smoke test passes outside the monorepo.

After this evidence exists, the package is considered publicly published.

## Smoke test

Run outside the monorepo.

Use the smoke scenario that matches the published distribution.

### Layered Composer package

```bash
mkdir /tmp/coretsia-packagist-smoke
cd /tmp/coretsia-packagist-smoke

composer init \
  --name=coretsia/smoke \
  --no-interaction

composer require <composer-package-name>:^MAJOR.MINOR
```

When the package owns a public PHP symbol, verify a symbol from that package public surface.

### `coretsia/framework`

```bash
mkdir /tmp/coretsia-framework-smoke
cd /tmp/coretsia-framework-smoke

composer init \
  --name=coretsia/framework-smoke \
  --no-interaction

composer require coretsia/framework:^MAJOR.MINOR
composer show coretsia/framework
```

### `coretsia/skeleton`

```bash
cd /tmp
rm -rf coretsia-application-smoke

composer create-project coretsia/skeleton coretsia-application-smoke "^MAJOR.MINOR"
cd coretsia-application-smoke
```

The created application MUST own its normal consumer-root structure and MUST NOT depend on monorepo filesystem topology.

A smoke test passes only when the selected distribution installs successfully from its public split repository / Packagist package outside the monorepo.

## Normal release procedure for published packages

Use this after the split repository and Packagist package already exist.

### 1. Prepare the monorepo release

Follow the canonical monorepo release procedure:

- [Releasing](releasing.md)

This guide does not duplicate release tag checks, changelog extraction, GitHub Release creation, or tag push commands.

### 2. Verify main branch sync after merge

After a feature branch is squash-merged into monorepo `main`, verify:

```text
split-publish.yml:
  updates each allowlisted package split repository main branch
  synchronizes coretsia/docs main

Packagist:
  sees updated dev-main for each submitted package
```

Feature branch pushes do not publish packages or documentation. Monorepo `main` pushes synchronize split repository `main` branches without creating release tags.

### 3. Verify release tag sync after tag push

After the canonical monorepo release tag is pushed, verify:

```text
release.yml:
  validates release invariants
  uploads split-plan evidence artifact
  creates GitHub Release

split-publish.yml:
  derives each allowlisted package subtree split
  derives the documentation projection from the same release source
  pushes main and the same release tag to each selected target

coretsia/docs:
  contains the exact release-tagged documentation projection

Packagist:
  receives GitHub hooks from submitted package split repositories
  exposes Composer stable versions
```

Do not manually scan all allowlisted split repositories for tag availability before release.

Split tag immutability is enforced by `.github/workflows/split-publish.yml`; if a split repository already contains the release tag, the workflow must fail instead of overwriting it.

## Failure policy

### GitHub App token creation fails

Do not add a deploy key as a workaround.

Check:

1. The split repository exists.
2. The split repository owner/name matches the deterministic split plan for a package target, or coretsia/docs for the documentation target.
3. The split repository is selected in the Coretsia split publisher GitHub App installation.
4. The GitHub App has Contents: Read and write.
5. The monorepo has vars.SPLIT_PUBLISH_APP_CLIENT_ID.
6. The monorepo has secrets.SPLIT_PUBLISH_APP_PRIVATE_KEY.
7. Repository Actions permissions allow actions/create-github-app-token@v3.

Fix the GitHub App configuration or Actions allowlist, then rerun the workflow.

### Split main push fails

Do not update Packagist manually as the canonical procedure.

Fix the workflow, rerun it, and verify the split repository received the expected commit.

### Split tag push fails because tag already exists

Do not overwrite published tags.

Investigate whether:

```text
the split tag already points to the correct split commit
or
a release mistake happened
```

If the tag is already public and wrong, treat this as a release incident. Do not retag silently.

### Packagist does not update

Check:

1. The split repository is public.
2. Packagist package URL points to the split repository, not the monorepo.
3. Packagist GitHub integration has access to the coretsia organization.
4. Package page does not show an auto-sync warning.
5. The submitted split repository received a push/tag event.

Manual Packagist Update may be used only as troubleshooting evidence, not as the canonical release path.

## Policy summary

- Package-specific publication evidence belongs in release notes or issue/PR records.
- Monorepo remains the source of truth.
- Split repositories are publish targets.
- Package split publishing is allowlist-driven through .github/split-publish-packages.json.
- The package publish allowlist stores package_id only.
- The shared matrix also contains exactly one separate documentation target: coretsia/docs.
- Documentation publication follows the content allowlist in docs/architecture/PACKAGING.md.
- Packagist watches submitted package split repositories only.
- Package discovery does not imply publication; only allowlisted packages are pushed to package split repositories.
- Split publishing uses the Coretsia split publisher GitHub App.
- Split repository write access is controlled by the GitHub App selected repositories list.
- Per-package SSH deploy keys are not part of the canonical split publishing model.
- Per-package split deploy-key Actions secrets are forbidden for split publishing.
- GitHub App authentication material is stored once in the monorepo Actions variable/secret pair.
- First Packagist package submission is a one-time bootstrap action.
- Normal package updates/releases must be automatic through GitHub integration.
- Monorepo dev workspace uses path repositories with generated release-line options.versions.
- Monorepo workspace internal coretsia/* dev constraints use release-line devVersion, for example 0.4.x-dev.
- Published and allowlisted package composer.json files must not contain manual version fields.
- Published and allowlisted package internal coretsia/* dependencies must not use dev-main.
- Published and allowlisted package internal coretsia/* dependencies must use release-line publicConstraint, for example ^0.4.0.
- Public package installation instructions must use stable SemVer constraints.
- Documentation is not a Composer package and is never submitted to Packagist.
- Feature branch pushes do not publish packages or documentation.
- Monorepo main pushes update split main without creating release tags.
- Release tag pushes propagate the same immutable tag to all selected targets, including coretsia/docs.
- Documentation-only changes do not justify a production release.
- A package is considered publicly published only after the split repository tag exists, Packagist exposes the corresponding Composer version, and the package installs successfully outside the monorepo.
