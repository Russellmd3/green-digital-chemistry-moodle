# GDTD-501 Moodle platform (UKZ / AGILE) — Module 3
Moodle (5.x branch) in Docker: Caddy (HTTPS) → Nginx → PHP-FPM, PostgreSQL 16, cron container, daily backup.

## Bring it up (target 15 min)
```bash
cp .env.example .env            # edit all passwords; never commit .env
set -a; . ./.env; set +a
./scripts/install.sh            # builds image, runs admin/cli/install.php, enables sslproxy
# open $MOODLE_URL (self-signed cert on localhost: accept the warning)
```
Then: Site admin → Notifications; Reports → Environment (all green/explained); H5P → Manage content types (load current types); outgoing mail → Mailpit (add `axllent/mailpit` service for tests); upload `users.csv` (`python3 scripts/make_users.py`); change admin password.
## Backup/restore
`./scripts/backup.sh` runs daily in the `backup` container (output in `./backups`). Restore on a clean stack: `./scripts/restore.sh backups/<timestamp>`; screenshot the restored course.
## Question bank
`python3 scripts/qb_to_gift.py qb.md questions/m3_questionbank.gift` then `scripts/verify_gift.py`.
## Verify before use
Confirm against docs.moodle.org: stable branch name, supported PHP version, web root (`/public` from 5.1), required PHP extensions.
