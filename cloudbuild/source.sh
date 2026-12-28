#!/usr/bin/env bash
set -euo pipefail
git config --global --add safe.directory /workspace
[[ $HEAD_SHA =~ ^[0-9a-f]{40}$ && $(git rev-parse HEAD) == "$HEAD_SHA" ]]
if [[ "$TRIGGER" == mixpost-cloud-check-pr ]]; then
  [[ "$PR" =~ ^[0-9]+$ ]]
  # Reading PR metadata prompts GitHub to refresh a stale test merge.
  # Never test the previous head or silently substitute the current base.
  remote=https://github.com/DucatiXInc/mixpost.git
  for attempt in 1 2 3 4; do
    curl --max-time 10 -fsS "https://api.github.com/repos/DucatiXInc/mixpost/pulls/$PR" >/dev/null || true
    if git fetch -q --depth=2 --no-tags "$remote" "refs/pull/$PR/merge" &&
       [[ $(git rev-parse FETCH_HEAD^2) == "$HEAD_SHA" ]]; then
      break
    fi
    if [[ $attempt == 4 ]]; then echo "Stale or unavailable GitHub test merge" >&2; exit 1; fi
    sleep 5
  done
  git checkout -q --detach FETCH_HEAD
else
  [[ "$TRIGGER" == mixpost-cloud-check || "$TRIGGER" == mixpost-cloud-check-weekly ]]
fi
git log -1 --format='Checking %H tree %T'
node scripts/check-iowa-build-staging.mjs

git rev-parse HEAD > /ci-proof/commit
git cat-file commit HEAD | sed -n '1,/^$/p' > /ci-proof/header
