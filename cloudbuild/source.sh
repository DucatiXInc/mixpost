#!/usr/bin/env bash
set -euo pipefail
git config --global --add safe.directory /workspace
[[ $HEAD_SHA =~ ^[0-9a-f]{40}$ && $(git rev-parse HEAD) == "$HEAD_SHA" ]]
if [[ "$TRIGGER" == mixpost-cloud-check-pr ]]; then
  [[ "$PR" =~ ^[0-9]+$ ]]
  git fetch -q --depth=2 --no-tags https://github.com/DucatiXInc/mixpost.git "refs/pull/$PR/merge"
  [[ $(git rev-parse FETCH_HEAD^2) == "$HEAD_SHA" ]]
  git checkout -q --detach FETCH_HEAD
else
  [[ "$TRIGGER" == mixpost-cloud-check ]]
fi
git log -1 --format='Checking %H tree %T'
node scripts/check-iowa-build-staging.mjs
