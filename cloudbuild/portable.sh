#!/usr/bin/env bash
# These use Lite dependencies. Candidate-only tests stay with frozen Pro.
set -euo pipefail
: "${CI_GROUPS?missing selection}"
export MIXPOST_VENDOR_AUTOLOAD="$PWD/vendor/autoload.php"
tests=ops/production-overrides/tests
# The matrix has no coverage driver. Keep the configured warning and assertion gates.
vendor/bin/phpunit --no-coverage "$tests/HealthEndpointTest.php"
if grep -qx youtube <<< "$CI_GROUPS"; then
  php "$tests/YoutubeAudienceQueueHookTest.php"
  php "$tests/YoutubeAudienceReportTest.php"
  php "$tests/YoutubeAudienceSnapshotTest.php"
fi
if grep -qx twitter <<< "$CI_GROUPS"; then
  php "$tests/ManagesTwitterResourcesTest.php"
fi
if grep -qx comments <<< "$CI_GROUPS"; then
  php ops/comment-sync/tests/SnapshotTest.php
fi
if grep -qx content <<< "$CI_GROUPS"; then
  php "$tests/PeachyPostVersionContentTest.php"
  php "$tests/PostFailureExplanationTest.php"
fi
