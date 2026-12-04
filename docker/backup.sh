#!/bin/sh
# Database backups for production. Runs in the `backup` service of
# compose.prod.yaml, which sets PGHOST, PGDATABASE, PGUSER and PGPASSWORD.
#
#   backup.sh daily            one backup now, then one every 24 hours
#   backup.sh once             one backup now
#   backup.sh restore <file>   REPLACE the database with a backup
#
# A backup holds what clients typed (names, phones) in plain text, and each
# worker's Pey key and CLABE encrypted with APP_KEY. Keep the files private,
# and keep APP_KEY somewhere else: without it those values cannot be read.
set -eu
set -o pipefail

umask 077

DIR=/backups
KEEP_DAYS="${BACKUP_KEEP_DAYS:-14}"

backup() {
    file="${DIR}/jale-$(date -u +%Y%m%dT%H%M%SZ).sql.gz"

    # Written under another name first: a backup that failed half way never
    # looks like a good one.
    pg_dump --no-owner --no-privileges --compress=9 --file="${file}.part"
    mv "${file}.part" "$file"

    find "$DIR" -name 'jale-*.sql.gz' -mtime "+${KEEP_DAYS}" -delete
    find "$DIR" -name '*.part' -mmin +60 -delete

    echo "backup: wrote ${file}"
}

restore() {
    file="$1"

    if [ ! -f "$file" ]; then
        echo "backup: ${file} does not exist. Backups are in ${DIR}:" >&2
        ls -1 "$DIR" >&2
        exit 1
    fi

    gunzip --test "$file"

    dropdb --maintenance-db=postgres --if-exists --force "$PGDATABASE"
    createdb --maintenance-db=postgres "$PGDATABASE"
    gunzip --stdout "$file" | psql --quiet --set ON_ERROR_STOP=1 > /dev/null

    echo "backup: restored ${file}"
}

case "${1:-}" in
    daily)
        while true; do
            backup || echo "backup: FAILED" >&2
            sleep 86400
        done
        ;;
    once)
        backup
        ;;
    restore)
        restore "${2:?Usage: backup.sh restore <file>}"
        ;;
    *)
        echo "Usage: backup.sh daily | once | restore <file>" >&2
        exit 1
        ;;
esac
