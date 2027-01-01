#!/usr/bin/env bash
# Puts a new version live, and goes back by itself when it is not healthy.
#   release.sh platform:2027-02-01
set -euo pipefail
cd "$(dirname "$0")"
NEW="${1:?Give the version, such as platform:2027-02-01}"
OLD="$(grep '^IMAGE=' .env | cut -d= -f2-)"
use() { sed -i "s|^IMAGE=.*|IMAGE=$1|" .env; }

docker compose up -d --wait db redis
docker compose exec -T --user root db sh -c 'mkdir -p /backup/full /backup/changes && chown postgres /backup /backup/full /backup/changes'
if docker compose ps --status running --services | grep -qx web; then ./backup.sh; fi
use "$NEW"
# A change to the database must also work with the version before it, so going back is always possible.
if docker compose run --rm -T web php artisan migrate --force && docker compose up -d --wait --wait-timeout 180; then
    docker compose exec -T web php artisan site:install
    echo "$NEW is live."
else
    echo "$NEW is not healthy. Going back to $OLD."
    use "$OLD"
    docker compose up -d --wait --wait-timeout 180
    exit 1
fi
