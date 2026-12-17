<div align="center">

# 🌿 Green and Digital Chemistry
### A complete Moodle course with H5P, quizzes, rubrics and a completion badge

![Moodle](https://img.shields.io/badge/Moodle-5.1-F98012?logo=moodle&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-Compose-2496ED?logo=docker&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-16-4169E1?logo=postgresql&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![H5P](https://img.shields.io/badge/H5P-17%20activities-1768C4)
![Status](https://img.shields.io/badge/status-prototype-yellow)

*MSc-level course for Egerton University, Kenya · 6 ECTS (about 150 h) · 8 weeks · English*

</div>

---

## 👥 Team

**Group No. 4230**

| # | Name | Group |
|:-:|------|:-----:|
| 1 | Muhammed Razal | 4230 |
| 2 | Sanandh Mathramkotte Satheeshan | 4230 |
| 3 | Aryal Shaji | 4230 |
| 4 | Aman Ahammed | 4230 |

---

## 📑 Contents

1. [About the project](#-about-the-project)
2. [What the course contains](#-what-the-course-contains)
3. [Repository layout](#-repository-layout)
4. [Quick start: the Moodle platform](#-quick-start-the-moodle-platform)
5. [Build the course](#-build-the-course)
6. [Users, backup and restore](#-users-backup-and-restore)
7. [Notes](#-notes)

---

## 🎯 About the project

This repository holds a Moodle 5.1 platform running in Docker, and the course **Green and Digital Chemistry** built on top of it. The course was created from six Egerton University modules, following the instruction file *Short Instruction 1*. Source materials were written by Prof J. Kibet, Dr D. Oeba and Dr M. Wamalwa.

> ⚠️ **Status: prototype.** Quiz questions, rubric wording, some assignment texts and some references were generated and need author review before real use. The welcome video has no voice-over, and the lecture videos exist as scripts and outlines only.

**Platform:** Caddy (HTTPS) → Nginx → PHP-FPM 8.3, PostgreSQL 16, a cron container, a daily backup container and Mailpit for test mail. Tested on Windows 11 with Docker Desktop (WSL 2). All commands are PowerShell.

---

## 📚 What the course contains

| Part | Content |
|------|---------|
| **Start here** | course description, rules, interactive welcome video with subtitles, introductions forum, expectations poll, ungraded diagnostic test (9 questions) |
| **Modules 1–6** | intro page, video lecture page (outline and transcript), lecture notes, e-textbook / slides / student lab manual, 2–3 H5P activities, poll, forum, practical assignment with a 4-level rubric, quiz of 9 questions |
| **Final** | ungraded draft outline, final project with rubric, final exam (15 questions, 1 attempt, 60 min) |
| **Closing** | reflection assignment and anonymous course evaluation |

**Modules**

1. Introduction to Green Chemistry
2. Life-Cycle Assessment and Green Solvents
3. Green Analytical Chemistry and Atom Economy
4. Sensors, Monitoring and Automation
5. AI and Machine Learning in Chemistry
6. Environmental Surveillance and Digital Monitoring

**Highlights**

- 🎬 **H5P (17 packages, 11 types):** Interactive Video, Course Presentation, Drag and Drop, Dialog Cards, Sort Paragraphs, Fill in the Blanks, Image Hotspots, Question Set, Branching Scenario, Summary, Mark the Words
- ❓ **Quizzes:** multiple choice, true/false, matching, short answer and numerical questions, imported from GIFT files
- 📊 **Grading:** quizzes 15 %, practical assignments 36 %, forum participation 9 %, final project 25 %, final exam 15 %. Pass mark 60 %
- 🏅 **Completion and badge:** pass the 6 module quizzes, the final project, the final exam and the reflection, with a course grade of at least 60 %. A badge is awarded automatically

---

## 🗂 Repository layout

```text
.
├── docker-compose.yml      Moodle stack (proxy, web, php, db, cron, backup, mailpit)
├── Dockerfile              PHP image
├── caddy/  nginx/  moodle/ configuration
├── scripts/                install, backup, restore, user and question-bank scripts
├── questions/              question bank for the platform project (Module 3)
├── docs/  analytics/       reports and notes
├── .env.example            copy to .env (never commit .env)
└── gdc_out/                Green and Digital Chemistry course
    ├── docs/               course concept and structure document
    ├── pages/              HTML for Moodle pages
    ├── gift/               quiz questions in GIFT format
    ├── assignments/        assignment texts and rubrics.json
    ├── h5p/                17 .h5p packages
    ├── resources/          e-textbooks, slides, student lab manuals
    ├── instructor/         answer keys and rubrics (teacher only)
    ├── video/              welcome video, subtitles, script
    ├── moodle_build/       build_course.php
    ├── finish/             finish_course.php and badge image
    └── manifest.json       course tree read by the builder
```

More detail is in [`gdc_out/README.md`](gdc_out/README.md).

---

## 🚀 Quick start: the Moodle platform

### 1. Bring it up

```powershell
cd <project folder>
copy .env.example .env
notepad .env                      # change all passwords; never commit .env
docker compose build
docker compose up -d db php
```

Make the data volume writable (first run only):

```powershell
docker compose exec php chown -R www-data:www-data /var/www/moodledata
```

Install Moodle from the command line, inside the container (a one-line command from PowerShell loses its quotes):

```powershell
docker compose exec -u www-data php sh
```

Then, inside the container:

```sh
cd /var/www/html
php admin/cli/install.php --lang=en --wwwroot="$MOODLE_URL" --dataroot=/var/www/moodledata \
  --dbtype=pgsql --dbhost=db --dbname="$POSTGRES_DB" --dbuser="$POSTGRES_USER" \
  --dbpass="$POSTGRES_PASSWORD" --fullname="GDTD-501 Moodle" --shortname="GDTD" \
  --adminuser="$MOODLE_ADMIN_USER" --adminpass="$MOODLE_ADMIN_PASS" \
  --adminemail="$MOODLE_ADMIN_EMAIL" --agree-license --non-interactive
grep -q sslproxy config.php || sed -i '/require_once/i $CFG->sslproxy = true;' config.php
grep -n sslproxy config.php
exit
```

Start everything and open <https://localhost> (accept the self-signed certificate warning):

```powershell
docker compose up -d
```

Check that the `sslproxy` line is in `config.php` only once:

```powershell
docker compose exec php grep -n sslproxy /var/www/html/config.php
```

It must print exactly one line: `$CFG->sslproxy = true;`

### 2. First checks in Moodle

1. **Site administration > Notifications**.
2. **Site administration > Server > Environment**. Everything is green except "Composer vendor directory", an optional informational check in Moodle 5.1.
3. **H5P content types** are not installed automatically. Run:
   ```powershell
   docker compose exec -u www-data php php admin/cli/scheduled_task.php --execute="\core\task\h5p_get_content_types_task"
   ```
   Then check <https://localhost/h5p/libraries.php> and <https://localhost/contentbank/index.php>.
4. **Mail:** Mailpit inbox at <http://localhost:8025>. In *Site administration > Server > Email > Outgoing mail configuration* set SMTP hosts to `mailpit:1025` and send a test message.
5. **Cron:** `docker compose logs cron --tail 20` shows "Cron run completed correctly".
6. **Security:** change the admin password. Email-based self-registration is disabled under *Plugins > Authentication > Manage authentication*.

---

## 🛠 Build the course

Full details are in [`gdc_out/README.md`](gdc_out/README.md). In short:

```powershell
# 1. Match H5P library versions to the installed ones
docker compose exec -T db psql -U moodle -d moodle -c "\copy (SELECT machine_name, major_version, minor_version FROM mdl_h5p_libraries) TO STDOUT WITH CSV HEADER" > versions.csv
python gdc_out\scripts\fit_h5p_versions.py versions.csv

# 2. Copy into the PHP container
docker compose cp gdc_out php:/tmp/gdc
docker compose exec -u root php chown -R www-data:www-data /tmp/gdc

# 3. Build the course (hidden), then finish it (enrolment, completion, badge)
docker compose exec -u www-data php php /tmp/gdc/moodle_build/build_course.php --dir=/tmp/gdc --start=2027-01-11 --reset
docker compose cp gdc_out\finish\badge php:/tmp/gdc/badge
docker compose cp gdc_out\finish\finish_course.php php:/tmp/gdc/finish_course.php
docker compose exec -u www-data php php /tmp/gdc/finish_course.php --dir=/tmp/gdc --show
```

---

## 💾 Users, backup and restore

### Users

```powershell
python scripts\make_users.py     # creates users.csv (not in Git: it has a test password)
```

Upload at *Site administration > Users > Accounts > Upload users*. `users.example.csv` shows the format without the password column.

### Backup

The `backup` container runs `scripts/backup.sh` daily into `backups\<timestamp>` (`db.dump` and `moodledata.tar.gz`, 7 days kept). Run one by hand:

```powershell
docker compose exec backup /scripts/backup.sh
```

> **config.php is not in the backup.** It lives in the Moodle code volume. Save a copy separately and never commit it:

```powershell
docker compose cp php:/var/www/html/config.php .\config.restore.php
```

### Restore test

On a clean stack, using a separate project name so the live data is untouched:

```powershell
docker compose stop
docker compose -p gdtdtest up -d db php
docker compose -p gdtdtest cp .\config.restore.php php:/var/www/html/config.php
docker compose -p gdtdtest cp backups\<timestamp>\db.dump db:/tmp/db.dump
docker compose -p gdtdtest exec db sh -c 'pg_restore --clean --if-exists --no-owner -U "$POSTGRES_USER" -d "$POSTGRES_DB" /tmp/db.dump'
docker compose -p gdtdtest cp backups\<timestamp>\moodledata.tar.gz php:/tmp/m.tgz
docker compose -p gdtdtest exec php sh -c 'chown www-data:www-data /var/www/html/config.php && tar -xzf /tmp/m.tgz -C /var/www/moodledata && chown -R www-data:www-data /var/www/moodledata'
docker compose -p gdtdtest exec -u www-data php php admin/cli/purge_caches.php
docker compose -p gdtdtest up -d web proxy
```

Open <https://localhost> and check the course. Clean up (keep `-p gdtdtest`, otherwise the live data is deleted):

```powershell
docker compose -p gdtdtest down -v
docker compose up -d
```

Without the moodledata step Moodle stops with `$CFG->dataroot is not writable`.

### Question bank (platform project, Module 3)

```powershell
python scripts\qb_to_gift.py qb.md questions\m3_questionbank.gift
python scripts\verify_gift.py
```

Import the GIFT file in the course question bank.

---

## 📝 Notes

- Course format "Topics" is called "Custom sections" in Moodle 5.1.
- Moodle 5.1: the web root is `/public`.
- Test accounts use invented names and `example.invalid` addresses.
- `.env`, `users.csv`, `config.restore.php` and `backups/` are git-ignored because they hold local settings and credentials.

---

<div align="center">

Made by **Group 4230** · Moodle 5.1 · Docker · H5P

</div>
