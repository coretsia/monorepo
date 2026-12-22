#!/usr/bin/env bash
#
# Coretsia Framework (Monorepo)
#
# Project: Coretsia Framework (Monorepo)
# Authors: Vladyslav Mudrichenko and contributors
# Copyright (c) 2026 Vladyslav Mudrichenko
#
# SPDX-FileCopyrightText: 2026 Vladyslav Mudrichenko
# SPDX-License-Identifier: Apache-2.0
#
# For contributors list, see git history.
# See LICENSE and NOTICE in the project root for full license information.

set -euo pipefail

export LC_ALL=C
export GIT_NO_REPLACE_OBJECTS=1
export GIT_NO_LAZY_FETCH=1

fail() {
  printf 'split-docs: %s\n' "$1" >&2
  exit 1
}

if [[ "$#" -ne 1 ]]; then
  fail 'expected one source commit SHA'
fi

source_commit="$1"
object_format="$(git rev-parse --show-object-format)" || fail 'repository unavailable'

case "$object_format" in
  sha1)
    [[ "$source_commit" =~ ^[0-9a-f]{40}$ ]] || fail 'invalid source commit SHA'
    ;;
  sha256)
    [[ "$source_commit" =~ ^[0-9a-f]{64}$ ]] || fail 'invalid source commit SHA'
    ;;
  *)
    fail 'unsupported Git object format'
    ;;
esac

if [[ "$(git cat-file -t "$source_commit" 2>/dev/null)" != commit ]]; then
  fail 'source commit unavailable'
fi

if [[ "$(git rev-parse --is-shallow-repository)" != false ]]; then
  fail 'complete Git history required'
fi

temp_dir="$(mktemp -d)"
trap 'rm -rf -- "$temp_dir"' EXIT
trap 'exit 1' HUP INT TERM

export GIT_INDEX_FILE="$temp_dir/index"

# Operate on committed first-parent snapshots, not the checked-out files.
# The existing publication workflow selects the main/release source commit.
git rev-list --first-parent --reverse "$source_commit" > "$temp_dir/history"

active=false
split_commit=''
previous_tree=''

while IFS= read -r commit; do
  if [[ "$active" == false ]]; then
    git ls-tree -z "$commit" -- .github/scripts/split-docs.sh > "$temp_dir/activation"
    if [[ ! -s "$temp_dir/activation" ]]; then
      continue
    fi

    IFS= read -r -d '' marker < "$temp_dir/activation"
    case "${marker%%$'\t'*}" in
      '100644 blob '*|'100755 blob '*)
        active=true
        ;;
      *)
        continue
        ;;
    esac
  fi

  git ls-tree -r -z "$commit" -- \
    docs/adr \
    docs/architecture \
    docs/guides \
    docs/ops \
    docs/ssot \
    docs/README.md \
    LICENSE \
    NOTICE \
    SECURITY.md > "$temp_dir/source-tree"

  # Reuse blob IDs directly. NUL-delimited index records preserve Git paths
  # without depending on quoting, checkout filters or working-tree encoding.
  : > "$temp_dir/entries"

  while IFS= read -r -d '' entry; do
    attributes="${entry%%$'\t'*}"
    path="${entry#*$'\t'}"
    mode="${attributes%% *}"
    kind_and_object="${attributes#* }"
    object_type="${kind_and_object%% *}"
    object_id="${kind_and_object#* }"

    allowed=false

    case "$path" in
      LICENSE|NOTICE|SECURITY.md|docs/README.md|docs/adr/*.md|docs/architecture/*.md|docs/guides/*.md|docs/ops/*.md|docs/ssot/*.md)
        allowed=true
        ;;
    esac

    if [[ "$allowed" != true || "$mode" != 100644 || "$object_type" != blob ]]; then
      if [[ "$commit" == "$source_commit" ]]; then
        fail 'unsupported documentation path, file type or mode'
      fi

      # A later corrected source can still be published: historical snapshots
      # never copy unsupported entries and do not replay metadata validation.
      continue
    fi

    printf '%s %s %s\t%s\0' "$mode" "$object_type" "$object_id" "${path#docs/}" >> "$temp_dir/entries"
  done < "$temp_dir/source-tree"

  git -c core.splitIndex=false -c core.fsmonitor=false \
    -c "core.hooksPath=$temp_dir" \
    read-tree --empty
  git -c core.splitIndex=false -c core.fsmonitor=false \
    -c "core.hooksPath=$temp_dir" \
    update-index -z --index-info < "$temp_dir/entries"
  tree="$(
    git -c core.splitIndex=false -c core.fsmonitor=false \
      -c "core.hooksPath=$temp_dir" \
      write-tree
  )"

  if [[ "$commit" == "$source_commit" ]]; then
    # The documentation README and canonical root policy/legal files are
    # mandatory at the selected source, even if its projected tree is unchanged.
    for required in README.md LICENSE NOTICE SECURITY.md; do
      if ! git cat-file -e "$tree:$required" 2>/dev/null; then
        fail "missing required root file: $required"
      fi
    done
  fi

  if [[ "$tree" == "$previous_tree" ]]; then
    continue
  fi

  parents=()
  if [[ -n "$split_commit" ]]; then
    parents=(-p "$split_commit")
  fi

  timestamp="$(git show --no-show-signature --no-notes -s --format=%ct "$commit")"
  [[ "$timestamp" =~ ^[0-9]+$ ]] || fail 'invalid source commit timestamp'

  split_commit="$(
    printf 'Coretsia documentation split\n\nSource-Commit: %s\n' "$commit" |
      GIT_AUTHOR_NAME='coretsia-split-publisher[bot]' \
        GIT_AUTHOR_EMAIL='actions@users.noreply.github.com' \
        GIT_COMMITTER_NAME='coretsia-split-publisher[bot]' \
        GIT_COMMITTER_EMAIL='actions@users.noreply.github.com' \
        GIT_AUTHOR_DATE="@$timestamp +0000" \
        GIT_COMMITTER_DATE="@$timestamp +0000" \
        git -c commit.gpgSign=false -c i18n.commitEncoding=UTF-8 \
          commit-tree "$tree" "${parents[@]}"
  )"

  previous_tree="$tree"
done < "$temp_dir/history"

if [[ "$active" != true || -z "$split_commit" ]]; then
  fail 'documentation split is not activated at the source commit'
fi

printf '%s\n' "$split_commit"
