#!/usr/bin/env bash
set -euo pipefail
docker pull mysql:8.4
docker pull redis:7-alpine
for php in 82 83; do
  docker build --build-arg PHP=php$php -t "ci-php:$php" - < cloudbuild/PHP.Dockerfile
done
lane() (
  set -euo pipefail
  php=$1 laravel=$2
  db=$(docker run -d --rm --network bridge -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=mixpost_test \
    -e MYSQL_USER=user -e MYSQL_PASSWORD=secret mysql:8.4)
  cache=
  trap 'docker rm -f $cache "$db" >/dev/null' EXIT
  cache=$(docker run -d --rm --network "container:$db" redis:7-alpine)
  for _ in {1..60}; do
    docker exec "$db" mysqladmin ping -h127.0.0.1 --silent 2>/dev/null && break
    sleep 2
  done
  docker exec "$db" mysqladmin ping -h127.0.0.1 --silent
  docker exec "$cache" redis-cli ping
  docker run --rm --network "container:$db" -v /workspace:/source:ro \
    -v "composer$php:/tmp/composer" -e COMPOSER_CACHE_DIR=/tmp/composer \
    -e DB_DATABASE=mixpost_test -e DB_USERNAME=user -e DB_PASSWORD=secret \
    -e DB_HOST=127.0.0.1 -e REDIS_HOST=127.0.0.1 -e REDIS_PORT=6379 -e DB_PORT=3306 \
    "ci-php:$php" bash /source/cloudbuild/test.sh "$laravel"
)
result=0
for laravel in 12 11 10; do
  lane 82 "$laravel" & left=$!
  lane 83 "$laravel" & right=$!
  wait "$left" || result=1
  wait "$right" || result=1
done
exit "$result"
