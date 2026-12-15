#!/bin/sh
# Usage (from host): ./scripts/restore.sh backups/<timestamp>   -- run on a CLEAN stack (docker compose up -d db php first)
set -eu
B="$1"
docker compose exec -T db pg_restore --clean --if-exists -U "$POSTGRES_USER" -d "$POSTGRES_DB" < "$B/db.dump"
docker compose run --rm -T -v "$PWD/$B":/in:ro php sh -c 'tar -xzf /in/moodledata.tar.gz -C /var/www/moodledata && chown -R www-data:www-data /var/www/moodledata'
docker compose exec php php admin/cli/purge_caches.php
echo "restore done"
