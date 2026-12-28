#!/usr/bin/env bash
set -euo pipefail
git config --global --add safe.directory /workspace
[[ $HEAD_SHA =~ ^[0-9a-f]{40}$ && $(git rev-parse HEAD) == "$HEAD_SHA" ]]
if [[ "$TRIGGER" == mixpost-cloud-check-pr ]]; then
  [[ "$PR" =~ ^[0-9]+$ ]]
  # Reading PR metadata prompts GitHub to refresh a stale test merge.
  # Never test the previous head or silently substitute the current base.
  remote=https://github.com/DucatiXInc/mixpost.git
  merge=
  for attempt in 1 2 3 4; do
    curl --max-time 10 -fsS "https://api.github.com/repos/DucatiXInc/mixpost/pulls/$PR" >/dev/null || true
    if git fetch -q --depth=2 --no-tags "$remote" "refs/pull/$PR/merge" &&
       [[ $(git rev-parse FETCH_HEAD^2) == "$HEAD_SHA" ]]; then
      merge=$(git rev-parse FETCH_HEAD)
      break
    fi
    # GitHub drops the synthetic ref immediately on merge. Search only the
    # first-parent history of main for an actual two-parent merge of this head.
    if git fetch -q --depth=64 --no-tags "$remote" refs/heads/main; then
      merge=$(git log --first-parent --format='%H %P' FETCH_HEAD |
        awk -v head="$HEAD_SHA" 'NF == 3 && $3 == head && !found {found=$1} END {print found}')
      if [[ -n "$merge" ]]; then break; fi
    fi
    if [[ $attempt != 4 ]]; then sleep 5; fi
  done
  if [[ ! "$merge" =~ ^[0-9a-f]{40}$ || $(git rev-parse "$merge^2") != "$HEAD_SHA" ]]; then
    echo "Stale or unavailable GitHub test merge" >&2
    exit 1
  fi
  git checkout -q --detach "$merge"
else
  [[ "$TRIGGER" == mixpost-cloud-check || "$TRIGGER" == mixpost-cloud-check-weekly ]]
fi
git log -1 --format='Checking %H tree %T'
node scripts/check-iowa-build-staging.mjs

git rev-parse HEAD > /ci-proof/commit
git cat-file commit HEAD | sed -n '1,/^$/p' > /ci-proof/header
