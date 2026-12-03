#!/usr/bin/env bash
# Tags the releases announced in CHANGELOG.md. Run by the tag job of split.yml on every
# push to main, with the tags fetched (fetch-depth: 0).
#
# Every version heading of CHANGELOG.md, for example "## [1.8.0] - 2026-12-03", that is
# newer than the latest stable tag gets its tag, on the commit of main that added the
# heading: the merge of its release pull request. A pending run that GitHub replaced
# with a newer one therefore loses no release, and no release takes a later merge.
#
# The split jobs then push to each split repository every tag it lacks, so a rerun
# finishes a release that a failed split left incomplete.
#
# Env: GITHUB_SHA.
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
  commit=$(git log --first-parent --diff-merges=first-parent --reverse --format=%H -G "$heading" "$GITHUB_SHA" -- "$changelog" | awk 'NR == 1')
  commit="${commit:-$GITHUB_SHA}"

  git tag -a "$tag" -m "Release ${tag}" "$commit"
  git push -q origin "refs/tags/${tag}"
  created+=("$tag")
  echo "Released ${tag} on ${commit}."
done

if [[ ${#created[@]} -eq 0 ]]; then
  echo "No new release."
fi
