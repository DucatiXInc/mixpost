#!/usr/bin/env bash
set -euo pipefail
apt-get update -qq
apt-get install -yqq --no-install-recommends git python3 patch >/dev/null
bash -n ops/production-overrides/peachy-start.sh
php ops/production-overrides/tests/TwitterAnalyticsCadenceTest.php
python3 ops/scripts/check-customization-register.py
python3 ops/production-overrides/tests/CustomizationRegisterTest.py
python3 ops/production-overrides/tests/FrozenUploadReleaseGateTest.py
python3 ops/production-overrides/tests/BlueskyPatchApplicationTest.py
python3 ops/production-overrides/tests/TwitterMediaPatchApplicationTest.py
python3 -B -m unittest discover -s ops/deploy/tests -p 'test_*.py'
