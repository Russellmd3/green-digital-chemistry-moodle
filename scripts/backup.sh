#!/bin/sh
# DB dump + moodledata archive. Keeps 7 days.
set -eu
TS=$(date +%Y%m%d-%H%M%S); D=/backups/$TS; mkdir -p "$D"
pg_dump -Fc > "$D/db.dump"
tar -czf "$D/moodledata.tar.gz" -C /var/www/moodledata --exclude=./cache --exclude=./localcache --exclude=./temp --exclude=./sessions .
find /backups -mindepth 1 -maxdepth 1 -type d -mtime +7 -exec rm -rf {} +
echo "backup ok $D"
