# Green and Digital Chemistry: build package

Everything in this folder was generated from the Egerton University module files. **Nothing here has been run on your Moodle yet.** Run the steps below and send me any error text.

## Folder
| Folder | Content |
|---|---|
| `docs/Course_concept_and_structure.docx` | Concept, home page text, tree, element types, outcome alignment, grading, timeline, issues found |
| `pages/` | Moodle page texts (course home, rules, per module: introduction, video lecture outline and transcript, notes, forum) |
| `gift/` | Quizzes in GIFT (diagnostic, 6 module quizzes, final exam) with explanations |
| `assignments/` | Assignment texts and `rubrics.json` |
| `h5p/` | 17 H5P packages of 11 types, including the interactive welcome video |
| `video/` | Welcome video (clean and captioned), `Welcome_video.vtt`, script; lecture scripts M1 to M6 |
| `resources/` | e-Textbooks, slides, student copies of lab manuals (answer keys removed) |
| `instructor/` | Answer keys, rubrics, FULL lab manuals with answer keys (do NOT upload) |
| `moodle_build/build_course.php` + `manifest.json` | One-command course builder |

## Option A: build everything with one command (PowerShell, in the project folder)
1. Unzip this package to `D:\AI_Practical\gdtd501\gdc_out`.
2. (Recommended) Fit the H5P library versions to your site. In `gdc_out`:
   ```powershell
   cd D:\AI_Practical\gdtd501
   docker compose exec -T db psql -U <DB_USER> -d <DB_NAME> -At -F "," -c "select machinename,majorversion,minorversion from mdl_h5p_libraries" | Out-File -Encoding ascii gdc_out\versions.csv
   cd gdc_out
   python scripts\fit_h5p_versions.py versions.csv
   cd ..
   ```
   (`<DB_USER>` and `<DB_NAME>` are in your `.env`. If a type is listed as MISSING, run the H5P content-types task again.)
3. Copy into the container and fix permissions:
   ```powershell
   docker compose cp gdc_out php:/tmp/gdc
   docker compose exec -u root php chown -R www-data:www-data /tmp/gdc
   ```
4. Build (change the start date to the Monday your course starts):
   ```powershell
   docker compose exec -u www-data php php /tmp/gdc/moodle_build/build_course.php --dir=/tmp/gdc --start=2027-01-11
   ```
   The script prints `[ OK ]` or `[FAIL]` for each step and the course URL at the end. It makes the course **hidden**; open it when you are happy.
   If one part fails, run again with a new short name and `--skip=` (for example `--skip=h5p,quiz,rubric,grades`) and do that part by hand (Option B).
5. Check as a teacher, then log in as one student (student1) to test.

## Option B: by hand (also the fallback)
1. **Course**: create it, format Custom sections, 9 sections named as in `docs/Course_concept_and_structure.docx` section 3.
2. **Pages**: Add an activity, Page, paste the HTML from `pages/` (use the editor's Source code button).
3. **Quizzes**: Question bank, Import, GIFT, choose each file in `gift/`; create the quiz, Add, from question bank. Grade to pass 60, 2 attempts (final exam 1 attempt, 60 minutes).
4. **H5P**: Content bank, Upload each file in `h5p/`; then Add activity, H5P, choose the file.
5. **Assignments**: paste text from `assignments/`; Advanced grading, Rubric, build from `instructor/Rubrics.docx` (or Import from `rubrics.json` if you convert it).
6. **Gradebook**: Setup, categories with weights 15, 36, 9, 25, 15 (see the concept document).

## Known limits (be honest in your report)
- The welcome video is silent (slides and captions). Add a voice-over from `video/Welcome_video_script.txt` or replace it with the teacher on camera. Module lecture videos are scripts only.
- Rubric level points (100, 80, 60, 0 percent), the quiz questions and the Modules 2, 4, 5, 6 assignment texts were written by the LLM from the module e-Textbooks. Authors must review them.
- Some references were written from memory; check them.
