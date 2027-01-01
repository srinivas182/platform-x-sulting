#!/usr/bin/env bash
# Brings a backup back into an EMPTY folder, up to a moment you choose. It never touches the running database.
#   restore.sh BACKUP_FOLDER NAME NEW_DATABASE_FOLDER NEW_FILES_FOLDER ["2027-02-01 10:15:00+00"]
set -euo pipefail
[ $# -ge 4 ] || { sed -n 2,4p "$0"; exit 1; }
BACKUP="$1"; NAME="$2"; DB="$3"; FILES="$4"; UNTIL="${5:-}"
FULL="$BACKUP/full/$NAME"
[ -f "$FULL/db/base.tar.gz" ] || { echo "There is no backup called $NAME."; exit 1; }
for d in "$DB" "$FILES"; do
    mkdir -p "$d"
    [ -z "$(ls -A "$d")" ] || { echo "$d is not empty. Choose a new folder."; exit 1; }
done

tar -xzf "$FULL/db/base.tar.gz" -C "$DB"
tar -xzf "$FULL/files.tar.gz" -C "$FILES"
chmod 700 "$DB"
{
    echo "restore_command = 'cp \"$BACKUP/changes/%f\" \"%p\"'"
    echo "recovery_target_action = 'promote'"
    [ -z "$UNTIL" ] || echo "recovery_target_time = '$UNTIL'"
    echo "archive_mode = off"
} >> "$DB/postgresql.auto.conf"
touch "$DB/recovery.signal"
echo "Ready. Start PostgreSQL 16 on $DB. It replays the changes and then opens."
