#!/bin/bash

# The whole suite, against one PHP version, in docker.
#
#   ./scripts/test.sh                       # 8.3, the floor
#   PHP_VERSION=8.6 ./scripts/test.sh
#
# Dependencies are resolved fresh for the requested interpreter, because the
# PHPUnit major that supports 8.3 is not the one that supports 8.6.

set -euo pipefail

cd "$(dirname "$0")/.."

PHP_VERSION="${PHP_VERSION:-8.3}"

./scripts/composer.sh update --no-interaction --no-progress

# The key is passed by name, so its value never reaches docker's command line,
# which any user on the box can read with ps.
docker run --rm \
    -v "$PWD:/app" -w /app \
    -e "INTERNETDATA_LIVE=${INTERNETDATA_LIVE:-}" \
    -e INTERNETDATA_API_KEY \
    "php:${PHP_VERSION}-cli" \
    php vendor/bin/phpunit "$@"
