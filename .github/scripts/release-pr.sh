#!/usr/bin/env bash
# Keeps the release pull request in step with the Unreleased section of CHANGELOG.md.
#
# Run by .github/workflows/release-pr.yml on every push to main. When Unreleased has
# entries, it commits on release/next the same CHANGELOG.md with Unreleased renamed to
# the next version, then opens or refreshes the pull request from release/next to main.
# When Unreleased is empty, it closes that pull request. Merging the pull request is the
# release: split.yml then tags the version.
#
# The next version follows the latest release, tagged or already merged in CHANGELOG.md:
#   major  UPGRADE.md changed since that release
#   minor  Unreleased has an Added, Changed, Deprecated or Removed section
#   patch  otherwise (Fixed, Security)
#
# Needs git, gh with GH_TOKEN, and a checkout with the tags (fetch-depth: 0).
set -euo pipefail

changelog=CHANGELOG.md
branch=release/next
base="${BASE_BRANCH:-main}"
today="${RELEASE_DATE:-$(TZ=America/Toronto date +%F)}"

unreleased=$(awk '/^## \[Unreleased\]/ { found = 1; next } found && /^## \[/ { exit } found' "$changelog")

open_pr=$(gh pr list --base "$base" --head "$branch" --state open --json number --jq '.[0].number // empty')

if ! grep -vE '^[[:space:]]*(###.*)?$' <<< "$unreleased" | grep -q .; then
  echo "Unreleased is empty, nothing to release."
  if [[ -n "$open_pr" ]]; then
    gh pr close "$open_pr" --delete-branch --comment "Unreleased is empty again: nothing left to release."
  fi
  exit 0
fi

# The latest stable tag, or a newer version already merged in CHANGELOG.md whose tag
# split.yml has not created yet.
latest=$(git tag -l 'v*' | grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' | sort -V | tail -n1 || true)
merged=$(grep -oE '^## \[[0-9]+\.[0-9]+\.[0-9]+\]' "$changelog" | tr -d '#[] ' | sort -V | tail -n1 || true)
current=$(printf '%s\n' "${latest#v}" "$merged" | grep . | sort -V | tail -n1 || true)
current="${current:-0.0.0}"
IFS=. read -r major minor patch <<< "$current"

# UPGRADE.md is compared with that release: its tag, or for a merged version still
# without one, the commit of main that added its heading.
since="$latest"
if [[ -n "$merged" && "v${current}" != "$latest" ]]; then
  heading="^## \[${current//./\\.}\]"
  since=$(git log --first-parent --diff-merges=first-parent --reverse --format=%H -G "$heading" HEAD -- "$changelog" | awk 'NR == 1')
fi

if [[ -n "$since" ]] && ! git diff --quiet "$since" HEAD -- UPGRADE.md 2> /dev/null; then
  bump=major
  version="$((major + 1)).0.0"
elif grep -qE '^### (Added|Changed|Deprecated|Removed)' <<< "$unreleased"; then
  bump=minor
  version="${major}.$((minor + 1)).0"
else
  bump=patch
  version="${major}.${minor}.$((patch + 1))"
fi

echo "Latest release ${current}, next ${version} (${bump})."

git config user.name "github-actions[bot]"
git config user.email "41898282+github-actions[bot]@users.noreply.github.com"

git checkout -q -B "$branch"

awk -v heading="## [${version}] - ${today}" '
  !done && /^## \[Unreleased\]/ { print; print ""; print heading; done = 1; next }
  { print }
' "$changelog" > "${changelog}.tmp"
mv "${changelog}.tmp" "$changelog"

git commit -q -am "release: ${version}"
git push -q --force origin "$branch"

body=$(mktemp)
{
  echo "Merging this pull request releases **v${version}** (${bump}, after v${current}): \`split.yml\` tags the merge commit and pushes the tag to every split repository, then Packagist publishes it."
  echo
  echo "The only change is in \`CHANGELOG.md\`: \`Unreleased\` becomes \`[${version}] - ${today}\`. Every merge to \`${base}\` refreshes this pull request, its version and its date. For another version, edit the heading here just before merging."
  echo
  echo "## Release notes"
  echo
  sed -e '/./,$!d' <<< "$unreleased"
} > "$body"

if [[ -n "$open_pr" ]]; then
  gh pr edit "$open_pr" --title "release: ${version}" --body-file "$body"
  echo "Refreshed pull request #${open_pr}."
else
  gh pr create --base "$base" --head "$branch" --title "release: ${version}" --body-file "$body"
fi
