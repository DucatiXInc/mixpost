#!/usr/bin/env bash
set -euo pipefail
# The new module is supplied entirely by the tracked Pro patch. Apply only
# this file in the throwaway Lite checkout with its locked date library.
file=resources/js/Components/Inbox/xReplySchedule.js
git apply --include="$file" ops/production-patches/x-inbox-daily-next-check-7.8.0.patch
node ops/x-reply-sync/next-check.test.mjs "$PWD"
