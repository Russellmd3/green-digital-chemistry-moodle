# Green and Digital Chemistry: Moodle course

A complete MSc-level Moodle course (Egerton University, Kenya) built from the six Egerton modules and the instruction file *Short Instruction 1*. 6 ECTS (about 150 h), 8 weeks, English.

Authors of the source materials: Prof J. Kibet, Dr D. Oeba, Dr M. Wamalwa.

> **Status: prototype.** Quiz questions, rubric wording, some assignment texts and some references were generated and need author review before real use. The welcome video has no voice-over; lecture videos exist as scripts and outlines only.

## What the course contains

| Part | Content |
|---|---|
| Start here | course description, rules, interactive welcome video with subtitles, introductions forum, expectations poll, ungraded diagnostic test (9 questions) |
| Modules 1-6 | intro page, video lecture page (outline, transcript), lecture notes, e-textbook / slides / student lab manual, 2-3 H5P activities, poll, forum, practical assignment with 4-level rubric, quiz (9 questions: MC, true/false, matching, short answer, numerical) |
| Final | ungraded draft outline, final project with rubric, final exam (15 questions, 1 attempt, 60 min) |
| Closing | reflection assignment, anonymous course evaluation |

- **Modules:** M1 Introduction to Green Chemistry; M2 Life-Cycle Assessment and Green Solvents; M3 Green Analytical Chemistry and Atom Economy; M4 Sensors, Monitoring and Automation; M5 AI and Machine Learning in Chemistry; M6 Environmental Surveillance and Digital Monitoring.
- **H5P (17 packages, 11 types):** Interactive Video, Course Presentation, Drag and Drop, Dialog Cards, Sort Paragraphs, Fill in the Blanks, Image Hotspots, Question Set, Branching Scenario, Summary, Mark the Words.
- **Grading:** quizzes 15 %, practical assignments 36 %, forum participation 9 %, final project 25 %, final exam 15 %. Pass mark 60 %.
- **Completion and badge:** pass the 6 module quizzes, final project, final exam and reflection, with a course grade of at least 60 %. A badge is awarded automatically.

## Folder layout

```
gdc_out/
  docs/            course concept and structure document
  pages/           HTML for Moodle pages
  gift/            quiz questions in GIFT format
  assignments/     assignment texts and rubrics.json
  h5p/             17 .h5p packages (+ index.json)
  resources/       e-textbooks, slides, student lab manuals (answer keys removed)
  video/           welcome video, subtitles (.vtt), script
  instructor/      answer keys and rubrics - TEACHER ONLY, keep this repo private
  moodle_build/    build_course.php (creates the whole course through Moodle APIs)
  finish/          finish_course.php + badge image (enrolment, completion, badge)
  scripts/         fit_h5p_versions.py
  manifest.json    the course tree that the builder reads
```

## Rebuild the course

Requires the Docker Moodle 5.1 stack from the repository root (`docker compose up -d`).

```powershell
# 1. Match H5P library versions to the installed ones
docker compose exec -T db psql -U moodle -d moodle -c "\copy (SELECT machine_name, major_version, minor_version FROM mdl_h5p_libraries) TO STDOUT WITH CSV HEADER" > versions.csv
python scripts\fit_h5p_versions.py versions.csv    # run from gdc_out

# 2. Copy into the PHP container
docker compose cp gdc_out php:/tmp/gdc
docker compose exec -u root php chown -R www-data:www-data /tmp/gdc

# 3. Build the course (hidden), then finish it
docker compose exec -u www-data php php /tmp/gdc/moodle_build/build_course.php --dir=/tmp/gdc --start=2027-01-11 --reset
docker compose cp gdc_out\finish\badge php:/tmp/gdc/badge
docker compose cp gdc_out\finish\finish_course.php php:/tmp/gdc/finish_course.php
docker compose exec -u www-data php php /tmp/gdc/finish_course.php --dir=/tmp/gdc --show
```

Alternatively restore `Green_and_Digital_Chemistry_backup.mbz` (if present) through Moodle: *Site administration > Courses > Restore course*.

## Not in this repository

`.env`, `users.csv`, `config.restore.php` and `backups/` hold local settings and credentials and are git-ignored.
