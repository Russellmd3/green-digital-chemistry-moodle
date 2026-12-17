<?php
// Finish the GDC-EGE course: enrol teacher, course completion, badge, optional students, optional unhide.
// php finish_course.php --dir=/tmp/gdc [--shortname=GDC-EGE] [--students=all] [--show]
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir.'/clilib.php');
require_once($CFG->libdir.'/completionlib.php');
require_once($CFG->libdir.'/badgeslib.php');
require_once($CFG->libdir.'/enrollib.php');
require_once($CFG->dirroot.'/course/lib.php');
require_once($CFG->dirroot.'/completion/criteria/completion_criteria_grade.php');
require_once($CFG->dirroot.'/completion/criteria/completion_criteria_activity.php');
require_once($CFG->dirroot.'/badges/criteria/award_criteria.php');

list($o,) = cli_get_params(['dir'=>'/tmp/gdc','shortname'=>'GDC-EGE','students'=>'','show'=>false,'help'=>false]);
\core\session\manager::set_user(get_admin());
global $DB, $USER;
$course = $DB->get_record('course', ['shortname'=>$o['shortname']], '*', MUST_EXIST);
function ok($m){ echo "[ OK ] $m\n"; }
function bad($m, Throwable $e){ echo "[FAIL] $m: ".get_class($e).': '.$e->getMessage().(isset($e->debuginfo)?' | DEBUG: '.$e->debuginfo:'').' | AT: '.basename($e->getFile()).':'.$e->getLine()."\n"; }

// 1. Enrol admin as teacher
try {
    $plugin = enrol_get_plugin('manual');
    $inst = $DB->get_record('enrol', ['courseid'=>$course->id,'enrol'=>'manual']);
    if (!$inst) { $plugin->add_instance($course); $inst = $DB->get_record('enrol', ['courseid'=>$course->id,'enrol'=>'manual'], '*', MUST_EXIST); }
    $teacher = $DB->get_field('role','id',['shortname'=>'editingteacher'], MUST_EXIST);
    $student = $DB->get_field('role','id',['shortname'=>'student'], MUST_EXIST);
    $plugin->enrol_user($inst, $USER->id, $teacher);
    ok("Enrolled admin as teacher");
    if ($o['students'] === 'all') {
        $n = 0;
        foreach ($DB->get_records_select('user', 'deleted=0 AND suspended=0 AND id>2 AND id<>?', [$USER->id]) as $u) {
            $plugin->enrol_user($inst, $u->id, $student); $n++;
        }
        ok("Enrolled $n site users as students");
    }
} catch (Throwable $e) { bad('Enrolment', $e); }

// 2. Course completion
try {
    $wanted = [];
    foreach (get_fast_modinfo($course)->get_cms() as $cm) {
        $n = $cm->name;
        if ($cm->modname === 'quiz' && (strpos($n,'Quiz M') === 0 || $n === 'Final exam')) $wanted[$cm->id] = 1;
        if ($cm->modname === 'assign' && (strpos($n,'Final project: Integrated') === 0 || strpos($n,'Reflection:') === 0)) $wanted[$cm->id] = 1;
    }
    $data = new stdClass();
    $data->id = $course->id;
    $data->criteria_activity = $wanted;
    $c = new completion_criteria_activity(); $c->update_config($data);
    $data2 = new stdClass(); $data2->id = $course->id; $data2->criteria_grade = 1; $data2->criteria_grade_value = 60;
    $g = new completion_criteria_grade(); $g->update_config($data2);
    $agg = new completion_aggregation(); $agg->course = $course->id; $agg->criteriatype = null; $agg->method = COMPLETION_AGGREGATION_ALL; $agg->save();
    ok("Course completion: ".count($wanted)." activities must be completed (passed) + course grade >= 60%");
} catch (Throwable $e) { bad('Course completion', $e); }

// 3. Badge
try {
    set_config('enablebadges', 1);
    set_config('badges_allowcoursebadges', 1);
    $name = 'Green and Digital Chemistry: course completed';
    $badgeid = $DB->get_field('badge','id',['name'=>$name,'courseid'=>$course->id]);
    if (!$badgeid) {
        $b = new stdClass();
        $b->id = null; $b->name = $name;
        $b->description = 'Awarded for completing the Green and Digital Chemistry course: passing all module quizzes, the final project, the final exam and the reflection, with a course grade of at least 60%.';
        $b->timecreated = time(); $b->timemodified = time(); $b->usercreated = $USER->id; $b->usermodified = $USER->id;
        $b->issuername = 'Egerton University (course demo)'; $b->issuerurl = $CFG->wwwroot; $b->issuercontact = 'noreply@example.com';
        $b->expiredate = null; $b->expireperiod = null; $b->type = BADGE_TYPE_COURSE; $b->courseid = $course->id;
        $b->messagesubject = 'Congratulations, you earned a badge'; $b->message = 'You have completed the course Green and Digital Chemistry and earned this badge.';
        $b->attachment = 1; $b->notification = 0; $b->status = BADGE_STATUS_INACTIVE; $b->version = ''; $b->language = 'en';
        $b->imageauthorname = ''; $b->imageauthoremail = ''; $b->imageauthorurl = ''; $b->imagecaption = 'Green and Digital Chemistry completion badge';
        $badgeid = $DB->insert_record('badge', $b, true);
    }
    $cls = class_exists('\core_badges\badge') ? '\core_badges\badge' : 'badge';
    $badge = new $cls($badgeid);
    $img = rtrim($o['dir'],'/').'/badge/green_digital_chemistry_badge.png';
    if (is_readable($img)) { badges_process_badge_image($badge, $img); ok("Badge image set"); } else { echo "[WARN] badge image not found at $img\n"; }
    if (!$DB->record_exists('badge_criteria', ['badgeid'=>$badgeid])) {
        $overall = award_criteria::build(['criteriatype'=>BADGE_CRITERIA_TYPE_OVERALL, 'badgeid'=>$badgeid]);
        $overall->save(['agg'=>BADGE_CRITERIA_AGGREGATION_ALL]);
        $cc = award_criteria::build(['criteriatype'=>BADGE_CRITERIA_TYPE_COURSE, 'badgeid'=>$badgeid, 'courseid'=>$course->id]);
        $cc->save(['agg'=>BADGE_CRITERIA_AGGREGATION_ALL, 'course_'.$course->id => $course->id]);
    }
    $badge = new $cls($badgeid);
    if ($badge->has_criteria()) { $badge->set_status(BADGE_STATUS_ACTIVE); ok("Badge created and ACTIVE (awarded on course completion)"); }
    else { echo "[WARN] badge has no criteria; left inactive\n"; }
} catch (Throwable $e) { bad('Badge', $e); }

// 4. Unhide
if ($o['show']) {
    try { course_change_visibility($course->id, true); ok("Course is now VISIBLE to enrolled students"); }
    catch (Throwable $e) { bad('Show course', $e); }
}
rebuild_course_cache($course->id, true);
echo "\nDONE. Course: {$CFG->wwwroot}/course/view.php?id={$course->id}\n";
