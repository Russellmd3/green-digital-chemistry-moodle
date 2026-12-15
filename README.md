# \# GDTD-501 Moodle platform (UKZ / AGILE) - Module 3

# 

# Moodle 5.1 (MOODLE\_501\_STABLE) in Docker on Windows: Caddy (HTTPS) -> Nginx -> PHP-FPM 8.3, PostgreSQL 16, cron container, daily backup, Mailpit for test mail.

# Tested on Windows 11 with Docker Desktop (WSL 2). Commands are PowerShell.

# 

# \## 1. Bring it up

# 

# ```powershell

# cd <project folder>

# copy .env.example .env

# notepad .env                      # change all passwords; never commit .env

# docker compose build

# docker compose up -d db php

# ```

# 

# Make the data volume writable (first run only):

# 

# ```powershell

# docker compose exec php chown -R www-data:www-data /var/www/moodledata

# ```

# 

# Install Moodle from the command line, inside the container (a one-line command from PowerShell loses its quotes):

# 

# ```powershell

# docker compose exec -u www-data php sh

# cd /var/www/html

# php admin/cli/install.php --lang=en --wwwroot="$MOODLE\_URL" --dataroot=/var/www/moodledata --dbtype=pgsql --dbhost=db --dbname="$POSTGRES\_DB" --dbuser="$POSTGRES\_USER" --dbpass="$POSTGRES\_PASSWORD" --fullname="GDTD-501 Moodle" --shortname="GDTD" --adminuser="$MOODLE\_ADMIN\_USER" --adminpass="$MOODLE\_ADMIN\_PASS" --adminemail="$MOODLE\_ADMIN\_EMAIL" --agree-license --non-interactive

# grep -q sslproxy config.php || sed -i '/require\_once/i $CFG->sslproxy = true;' config.php

# grep -n sslproxy config.php

# exit

# ```

# 

# Then start everything and open https://localhost (accept the self-signed certificate warning):

# 

# ```powershell

# docker compose up -d

# ```

# 

# Add this line to config.php once (check it is there only once):

# 

# ```powershell

# docker compose exec php grep -n sslproxy /var/www/html/config.php

# ```

# It must print exactly one line: `$CFG->sslproxy = true;`

# 

# \## 2. First checks in Moodle

# 

# 1\. Site administration > Notifications.

# 2\. Site administration > Server > Environment. Everything is green except "Composer vendor directory", an optional informational check in Moodle 5.1.

# 3\. H5P content types are not installed automatically. Run:

# &#x20;  ```powershell

# &#x20;  docker compose exec -u www-data php php admin/cli/scheduled\_task.php --execute="\\core\\task\\h5p\_get\_content\_types\_task"

# &#x20;  ```

# &#x20;  Then check https://localhost/h5p/libraries.php and https://localhost/contentbank/index.php.

# 4\. Mail: Mailpit inbox at http://localhost:8025. In Site administration > Server > Email > Outgoing mail configuration set SMTP hosts to `mailpit:1025` and send a test message.

# 5\. Cron: `docker compose logs cron --tail 20` shows "Cron run completed correctly".

# 6\. Security: change the admin password; Email-based self-registration is disabled under Plugins > Authentication > Manage authentication.

# 

# \## 3. Users

# 

# ```powershell

# python scripts\\make\_users.py     # creates users.csv (not in Git: it has a test password)

# ```

# Upload at Site administration > Users > Accounts > Upload users. `users.example.csv` shows the format without the password column.

# 

# \## 4. Backup and restore

# 

# The `backup` container runs `scripts/backup.sh` daily into `backups\\\\<timestamp>` (db.dump and moodledata.tar.gz, 7 days kept). Run one by hand:

# 

# ```powershell

# docker compose exec backup /scripts/backup.sh

# ```

# 

# \*\*config.php is not in the backup.\*\* It lives in the Moodle code volume. Save a copy separately and never commit it:

# 

# ```powershell

# docker compose cp php:/var/www/html/config.php .\\config.restore.php

# ```

# 

# Restore test on a clean stack (a separate project name, so the live data is untouched):

# 

# ```powershell

# docker compose stop

# docker compose -p gdtdtest up -d db php

# docker compose -p gdtdtest cp .\\config.restore.php php:/var/www/html/config.php

# docker compose -p gdtdtest cp backups\\<timestamp>\\db.dump db:/tmp/db.dump

# docker compose -p gdtdtest exec db sh -c 'pg\_restore --clean --if-exists --no-owner -U "$POSTGRES\_USER" -d "$POSTGRES\_DB" /tmp/db.dump'

# docker compose -p gdtdtest cp backups\\<timestamp>\\moodledata.tar.gz php:/tmp/m.tgz

# docker compose -p gdtdtest exec php sh -c 'chown www-data:www-data /var/www/html/config.php \&\& tar -xzf /tmp/m.tgz -C /var/www/moodledata \&\& chown -R www-data:www-data /var/www/moodledata'

# docker compose -p gdtdtest exec -u www-data php php admin/cli/purge\_caches.php

# docker compose -p gdtdtest up -d web proxy

# ```

# Open https://localhost and check the course. Clean up (keep `-p gdtdtest`, otherwise the live data is deleted):

# 

# ```powershell

# docker compose -p gdtdtest down -v

# docker compose up -d

# ```

# 

# Without the moodledata step Moodle stops with "$CFG->dataroot is not writable".

# 

# \## 5. Question bank

# 

# ```powershell

# python scripts\\qb\_to\_gift.py qb.md questions\\m3\_questionbank.gift

# python scripts\\verify\_gift.py

# ```

# Import the GIFT file in the course question bank.

# 

# \## 6. Notes

# 

# \- Course format "Topics" is called "Custom sections" in Moodle 5.1.

# \- Moodle 5.1: web root is `/public`.

# \- Test accounts use invented names and example.invalid addresses.

