#!/usr/bin/env bash
# Tags the releases announced in CHANGELOG.md. Run by the tag job of split.yml on every
# push to main, with the tags fetched (fetch-depth: 0).
#
# Every version heading of CHANGELOG.md, for example "## [1.8.0] - 2026-12-03", that is
# newer than the latest stable tag gets its tag, on the commit of main that added the
# heading: the merge of its release pull request. A pending run that GitHub replaced
# with a newer one therefore loses no release, and no release takes a later merge.
#
# Writes to GITHUB_OUTPUT "tags": the releases of this push, created now or already
# there, so that a rerun pushes again the tags a failed split left out.
#
# Env: GITHUB_SHA, GITHUB_OUTPUT, BEFORE (the previous tip of main, may be empty).
set -euo pipefail

changelog=CHANGELOG.md

stable_tags() { git tag -l 'v*' | grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' || true; }
newest() { printf '%s\n' "$@" | sort -V | tail -n1; }

latest=$(stable_tags | sort -V | tail -n1)

announced=()
while read -r version; do
  [[ -n "$version" ]] && announced+=("$version")
done < <(grep -oE '^## \[[0-9]+\.[0-9]+\.[0-9]+\]' "$changelog" | tr -d '#[] ' || true)

first="${announced[0]:-}"
if [[ -n "$first" && -n "$latest" ]] \
  && ! git rev-parse -q --verify "refs/tags/v${first}" > /dev/null \
  && [[ "$(newest "$latest" "v${first}")" != "v${first}" ]]; then
  echo "::error::CHANGELOG.md announces v${first}, which is not newer than ${latest}."
  exit 1
fi

git config user.name "github-actions[bot]"
git config user.email "41898282+github-actions[bot]@users.noreply.github.com"

created=()

for version in $(printf '%s\n' ${announced[@]+"${announced[@]}"} | sort -uV); do
  tag="v${version}"

  if git rev-parse -q --verify "refs/tags/${tag}" > /dev/null; then
    continue
  fi
  if [[ -n "$latest" && "$(newest "$latest" "$tag")" != "$tag" ]]; then
    continue
  fi

  heading="^## \[${version//./\\.}\]"
  commit=$(git log --first-parent --diff-merges=first-parent --reverse --format=%H -G "$heading" "$GITHUB_SHA" -- "$changelog" | head -n1)
  commit="${commit:-$GITHUB_SHA}"

  git tag -a "$tag" -m "Release ${tag}" "$commit"
  git push -q origin "refs/tags/${tag}"
  created+=("$tag")
  echo "Released ${tag} on ${commit}."
done

# The commits of this push: from the previous tip of main, when known, to this one.
if [[ -n "${BEFORE:-}" && ! "$BEFORE" =~ ^0+$ ]] && git cat-file -e "${BEFORE}^{commit}" 2> /dev/null; then
  commits=$(git rev-list "${BEFORE}..${GITHUB_SHA}")
else
  commits="$GITHUB_SHA"
fi

existing=()
for commit in $commits; do
  while read -r tag; do
    [[ "$tag" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]] && existing+=("$tag")
  done < <(git tag --points-at "$commit")
done

tags=$(printf '%s\n' ${created[@]+"${created[@]}"} ${existing[@]+"${existing[@]}"} | grep . | sort -uV | tr '\n' ' ' || true)
tags="${tags% }"

if [[ -z "$tags" ]]; then
  echo "No release in this push."
fi

echo "tags=${tags}" >> "$GITHUB_OUTPUT"
