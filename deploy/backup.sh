#!/usr/bin/env bash
# A full backup of the database and the files. Run it every night on the server:
#   15 1 * * * /srv/platform/deploy/backup.sh >> /var/log/platform-backup.log 2>&1
# Between two nights, the database saves its changes by itself (see compose.yml).
set -euo pipefail
cd "$(dirname "$0")"

KEEP_DAYS="${KEEP_DAYS:-35}"
NAME="$(date -u +%Y%m%d-%H%M%S)"
# The tests replace these three, so the same script is tested without Docker.
IN_DB="${IN_DB:-docker compose exec -T db}"
IN_APP="${IN_APP:-docker compose exec -T web}"
BACKUP="${BACKUP:-/backup}"
FILES="${FILES:-/var/www/html/storage/app}"
DB_USER="${DB_USER:-xs}"

$IN_DB sh -c "mkdir -p '$BACKUP/full' '$BACKUP/changes' && pg_basebackup -U '$DB_USER' -D '$BACKUP/full/$NAME.part/db' -Ft -z -X fetch --checkpoint=fast"
$IN_APP sh -c "tar -C '$FILES' --exclude=private/exports -czf - ." | $IN_DB sh -c "cat > '$BACKUP/full/$NAME.part/files.tar.gz'"
# An unfinished or broken backup must never look like a good one.
$IN_DB sh -c "gzip -t '$BACKUP/full/$NAME.part/db/base.tar.gz' '$BACKUP/full/$NAME.part/files.tar.gz' && mv '$BACKUP/full/$NAME.part' '$BACKUP/full/$NAME'"
$IN_DB sh -c "find '$BACKUP/full' -mindepth 1 -maxdepth 1 -type d -mtime +$KEEP_DAYS -exec rm -r {} + ; find '$BACKUP/changes' -type f -mtime +$KEEP_DAYS -delete"
$IN_APP php artisan backup:note last
echo "$(date -u +%FT%TZ) backup $NAME is ready"
