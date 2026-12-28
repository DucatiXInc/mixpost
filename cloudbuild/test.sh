#!/usr/bin/env bash
set -euo pipefail
cp -a /source/. .
echo "Testing PHP $(php -r 'echo PHP_VERSION;')"
composer install --prefer-dist --no-interaction --no-progress
php -r 'require "vendor/autoload.php"; $v=Illuminate\Foundation\Application::VERSION; echo "Resolved Laravel $v\n"; exit(explode(".", $v)[0] === "12" ? 0 : 1);'
composer test
bash cloudbuild/portable.sh
