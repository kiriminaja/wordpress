#!/usr/bin/env bash
# Commit the prepared release files and add that single commit to main.
# Used by the Publish workflow. Safe to rerun: a release already on main is left alone.
# Usage: scripts/push-release-commit.sh <version>
set -euo pipefail

version="${1:?Usage: scripts/push-release-commit.sh <version>}"

git add -- kiriminaja.php readme.txt lang/*.po lang/*.pot
if git diff --cached --quiet; then
	echo "The tagged commit already contains the v${version} release files."
	exit 0
fi
git commit --quiet -m "chore: release v${version}"
release_commit="$(git rev-parse HEAD)"

for attempt in 1 2 3; do
	git fetch --quiet origin +refs/heads/main:refs/remotes/origin/main
	if git grep -q -e "^= ${version//./\\.} =\$" refs/remotes/origin/main -- readme.txt; then
		echo "main already contains v${version}."
		exit 0
	fi
	# Pull requests may have merged since the tag, so apply only the release commit to the latest main.
	git checkout --quiet --detach refs/remotes/origin/main
	if ! git cherry-pick "$release_commit" >/dev/null; then
		git cherry-pick --abort
		git checkout --quiet --detach "$release_commit"
		echo "::error::The v${version} release files conflict with main. Nothing was published."
		exit 1
	fi
	if git push --quiet origin HEAD:refs/heads/main; then
		git checkout --quiet --detach "$release_commit"
		echo "Committed v${version} to main."
		exit 0
	fi
	git checkout --quiet --detach "$release_commit"
	echo "Push attempt ${attempt} failed."
done

echo "::error::Could not push the v${version} commit to main. Check that the RELEASE_DEPLOY_KEY secret holds a deploy key with write access, then rerun this workflow. Nothing was published."
exit 1
