#!/usr/bin/env bash
set -euo pipefail
cp -a /source/. .
echo "Testing PHP $(php -r 'echo PHP_VERSION;') Laravel $1"
case "$1" in
  10) composer require --no-update --dev 'orchestra/testbench:^8' 'nunomaduro/collision:^7' 'pestphp/pest-plugin-laravel:^2' ;;
  11|12) ;;
  *) exit 2 ;;
esac
composer require --no-update "illuminate/contracts:^$1.0"
composer update --prefer-dist --no-interaction --no-progress
php -r 'require "vendor/autoload.php"; $v=Illuminate\Foundation\Application::VERSION; echo "Resolved Laravel $v\n"; exit(explode(".", $v)[0] === $argv[1] ? 0 : 1);' "$1"
composer test
