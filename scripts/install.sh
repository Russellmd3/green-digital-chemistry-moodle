#!/bin/sh
# One-off CLI install (no web installer). Run: set -a; . ./.env; set +a; ./scripts/install.sh
set -eu
docker compose up -d --build db php
docker compose exec -u www-data php php admin/cli/install.php \
  --lang=en --wwwroot="$MOODLE_URL" --dataroot=/var/www/moodledata \
  --dbtype=pgsql --dbhost=db --dbname="$POSTGRES_DB" --dbuser="$POSTGRES_USER" --dbpass="$POSTGRES_PASSWORD" \
  --fullname="GDTD-501 Moodle" --shortname="GDTD" \
  --adminuser="$MOODLE_ADMIN_USER" --adminpass="$MOODLE_ADMIN_PASS" --adminemail="$MOODLE_ADMIN_EMAIL" \
  --agree-license --non-interactive
docker compose exec php sh -c "grep -q sslproxy config.php || sed -i \"/require_once/i \\\\\\\$CFG->sslproxy = true;\" config.php"
docker compose up -d
