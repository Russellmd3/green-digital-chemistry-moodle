<?php
// GDC-EGE course builder for Moodle 5.1. Run inside the php container:
//   php /tmp/gdc/moodle_build/build_course.php --dir=/tmp/gdc --start=2027-01-11 [--shortname=GDC-EGE] [--skip=h5p,quiz]
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir.'/clilib.php');
require_once($CFG->dirroot.'/course/lib.php');
require_once($CFG->dirroot.'/course/modlib.php');
require_once($CFG->libdir.'/gradelib.php');
require_once($CFG->libdir.'/grade/constants.php');
require_once($CFG->dirroot.'/grade/grading/lib.php');
require_once($CFG->dirroot.'/question/format.php');
require_once($CFG->dirroot.'/question/format/gift/format.php');
require_once($CFG->dirroot.'/mod/quiz/locallib.php');

list($o, $unrec) = cli_get_params(['dir'=>'', 'start'=>'', 'shortname'=>'', 'skip'=>'', 'reset'=>false, 'first'=>false, 'help'=>false], ['h'=>'help']);
if ($o['help'] || !$o['dir'] || !$o['start']) { echo "Usage: php build_course.php --dir=/tmp/gdc --start=YYYY-MM-DD [--shortname=CODE] [--skip=h5p,quiz,rubric,grades]\n"; exit(0); }
$DIR = rtrim($o['dir'], '/'); $skip = array_filter(explode(',', $o['skip']));
$man = json_decode(file_get_contents("$DIR/manifest.json"), true);
$rubrics = json_decode(file_get_contents("$DIR/assignments/rubrics.json"), true);
\core\session\manager::set_user(get_admin());
global $USER, $DB;
$tz = 'Europe/Kiev';
$start = new DateTime($o['start'].' 00:00:00', new DateTimeZone($tz));
function due($week) { global $start; $d = clone $start; $d->modify('+'.($week*7-1).' days'); $d->setTime(23,55); return $d->getTimestamp(); }
$LOG = [];
function errmsg(Throwable $e) {
    global $DB;
    $m = get_class($e).': '.$e->getMessage();
    if (property_exists($e, 'debuginfo') && $e->debuginfo) $m .= ' | DEBUG: '.$e->debuginfo;
    if (property_exists($e, 'sql') && $e->sql) $m .= ' | SQL: '.$e->sql;
    $m .= ' | AT: '.basename($e->getFile()).':'.$e->getLine();
    try { if ($DB->is_transaction_started()) { $DB->force_transaction_rollback(); } } catch (Throwable $x) {}
    return $m;
}
function logit($ok, $what, $msg='') {
    global $o;
    if (!$ok && !empty($o['first'])) { echo "[FAIL] $what - $msg\n"; echo "Stopped after the first failure (--first).\n"; exit(1); } global $LOG; $LOG[] = [$ok, $what, $msg]; echo ($ok?'[ OK ] ':'[FAIL] ').$what.($msg?" - $msg":'')."\n"; }
function html($path) { global $DIR; return file_get_contents("$DIR/$path"); }
function draft_file($path) {
    global $USER, $DIR;
    $fs = get_file_storage(); $itemid = file_get_unused_draft_itemid();
    $fs->create_file_from_pathname(['contextid'=>context_user::instance($USER->id)->id,'component'=>'user','filearea'=>'draft','itemid'=>$itemid,'filepath'=>'/','filename'=>basename($path)], "$DIR/$path");
    return $itemid;
}

// ---------- course ----------
$shortname = $o['shortname'] ?: $man['course']['shortname'];
if (!empty($o['reset']) && ($old = $DB->get_record('course', ['shortname'=>$shortname]))) { delete_course($old->id, false); echo "Deleted old course id {$old->id}\n"; }
if ($DB->record_exists('course', ['shortname'=>$shortname])) { cli_error("Course $shortname already exists. Use --shortname=OTHER or delete it first."); }
$data = new stdClass();
$data->fullname = $man['course']['fullname']; $data->shortname = $shortname;
$data->category = core_course_category::get_default()->id;
$data->summary = html($man['course']['summary_file']); $data->summaryformat = FORMAT_HTML;
$data->format = 'topics'; $data->startdate = $start->getTimestamp(); $data->visible = 0;
$data->enablecompletion = 1; $data->lang = 'en';
$course = create_course($data);
logit(true, "Course created (id {$course->id}), hidden from students");
$nsec = count($man['sections']);
course_create_sections_if_missing($course, range(0, $nsec-1));
rebuild_course_cache($course->id, true);
$modinfo = get_fast_modinfo($course);
foreach ($man['sections'] as $i => $s) {
    $sec = $modinfo->get_section_info($i);
    course_update_section($course, $sec, ['name'=>$s['name'], 'summary'=>$s['summary'], 'summaryformat'=>FORMAT_HTML]);
}
logit(true, "Sections 0..".($nsec-1)." named");

// ---------- grade categories ----------
$GCAT = [];
if (!in_array('grades', $skip)) {
    try {
        $gcourse = grade_category::fetch_course_category($course->id);
        $gcourse->aggregation = GRADE_AGGREGATE_WEIGHTED_MEAN; $gcourse->update();
        foreach ($man['gradecats'] as [$name, $weight]) {
            $c = new grade_category(['courseid'=>$course->id, 'fullname'=>$name, 'parent'=>$gcourse->id], false);
            $c->apply_default_settings(); $c->aggregation = GRADE_AGGREGATE_MEAN; $c->insert();
            $c->load_grade_item(); $c->grade_item->aggregationcoef = $weight; $c->grade_item->update();
            $GCAT[$name] = $c->id;
        }
        logit(true, 'Gradebook categories and weights created');
    } catch (Throwable $e) { logit(false, 'Gradebook categories', errmsg($e)); }
}
function put_in_gradecat($modname, $instance, $catname) {
    global $course, $GCAT;
    if (!$catname || empty($GCAT[$catname])) return;
    $gi = grade_item::fetch(['itemtype'=>'mod','itemmodule'=>$modname,'iteminstance'=>$instance,'courseid'=>$course->id,'itemnumber'=>0]);
    if ($gi) { $gi->set_parent($GCAT[$catname]); }
}

// ---------- helpers per module type ----------
function base($s, $type, $name, $intro='') {
    global $course, $DB;
    $m = new stdClass();
    $m->modulename = $type; $m->module = $DB->get_field('modules','id',['name'=>$type], MUST_EXIST); $m->course = $course->id; $m->section = $s; $m->visible = 1; $m->visibleoncoursepage = 1;
    $m->name = $name; $m->intro = $intro; $m->introformat = FORMAT_HTML; $m->showdescription = 0;
    $m->cmidnumber = ''; $m->availabilityconditionsjson = ''; $m->completionunlocked = 1;
    $m->groupmode = 0; $m->groupingid = 0; $m->downloadcontent = 1; $m->completionexpected = 0; $m->lang = '';
    return $m;
}
function add_page($s, $it) {
    global $course; $m = base($s, 'page', $it['name']);
    $m->page = ['text'=>html($it['file']), 'format'=>FORMAT_HTML, 'itemid'=>0];
    $m->display = 5; $m->printintro = 0; $m->printlastmodified = 1; $m->popupwidth = 620; $m->popupheight = 450;
    $m->completion = COMPLETION_TRACKING_AUTOMATIC; $m->completionview = 1;
    return add_moduleinfo($m, $course);
}
function add_resource($s, $it) {
    global $course; $m = base($s, 'resource', $it['name']);
    $m->files = draft_file($it['file']); $m->display = 0; $m->showsize = 1; $m->showtype = 1; $m->showdate = 0; $m->printintro = 0; $m->filterfiles = 0;
    $m->completion = COMPLETION_TRACKING_AUTOMATIC; $m->completionview = 1;
    return add_moduleinfo($m, $course);
}
function add_h5p($s, $it) {
    global $course; $m = base($s, 'h5pactivity', $it['name']);
    $fitted = 'h5p/fitted/'.basename($it['file']); $m->packagefile = draft_file(file_exists("$GLOBALS[DIR]/$fitted") ? $fitted : $it['file']); $m->displayoptions = 0; $m->enabletracking = 1; $m->grademethod = 1; $m->reviewmode = 1; $m->grade = 0;
    $m->completion = COMPLETION_TRACKING_AUTOMATIC; $m->completionview = 1;
    return add_moduleinfo($m, $course);
}
function add_forum($s, $it) {
    global $course; $m = base($s, 'forum', $it['name'], $it['text']);
    $m->type = 'general'; $m->forcesubscribe = 0; $m->trackingtype = 1; $m->maxbytes = 0; $m->maxattachments = 1; $m->assessed = 0; $m->scale = 0;
    $m->blockperiod = 0; $m->blockafter = 0; $m->warnafter = 0; $m->grade_forum = 0; $m->displaywordcount = 0; $m->lockdiscussionafter = 0;
    $m->completion = COMPLETION_TRACKING_AUTOMATIC; $m->completionposts = 1; $m->completiondiscussions = 0; $m->completionreplies = 0;
    if (!empty($it['week'])) { $m->duedate = due($it['week']); $m->cutoffdate = 0; }
    return add_moduleinfo($m, $course);
}
function add_choice($s, $it) {
    global $course; $m = base($s, 'choice', $it['name'], '<p>Choose one option. Results are shown anonymously after you answer.</p>');
    $m->option = $it['options']; $m->limit = array_fill(0, count($it['options']), 0); $m->limitanswers = 0; $m->allowmultiple = 0; $m->allowupdate = 1;
    $m->showresults = 1; $m->publish = 0; $m->showunanswered = 0; $m->includeinactive = 1; $m->display = 0; $m->showavailable = 0;
    $m->timeopen = 0; $m->timeclose = 0; $m->showpreview = 0; $m->completion = COMPLETION_TRACKING_AUTOMATIC; $m->completionsubmit = 1;
    return add_moduleinfo($m, $course);
}
function add_assign($s, $it) {
    global $course, $rubrics; $m = base($s, 'assign', $it['name'], html($it['file']));
    $m->showdescription = 1; $m->alwaysshowdescription = 1; $m->submissiondrafts = 0; $m->requiresubmissionstatement = 0; $m->sendnotifications = 0;
    $m->sendlatenotifications = 0; $m->sendstudentnotifications = 1; $m->duedate = !empty($it['week']) ? due($it['week']) : 0; $m->cutoffdate = 0; $m->gradingduedate = 0;
    $m->allowsubmissionsfromdate = 0; $m->grade = isset($it['grade']) ? $it['grade'] : 100; $m->teamsubmission = 0; $m->requireallteammemberssubmit = 0;
    $m->blindmarking = 0; $m->hidegrader = 0; $m->markingworkflow = 0; $m->markingallocation = 0; $m->attemptreopenmethod = 'none'; $m->maxattempts = 1;
    $m->preventsubmissionnotingroup = 0; $m->teamsubmissiongroupingid = 0;
    $m->assignsubmission_file_enabled = 1; $m->assignsubmission_file_maxfiles = 3; $m->assignsubmission_file_maxsizebytes = 0; $m->assignsubmission_file_filetypes = '';
    $m->assignsubmission_onlinetext_enabled = 1; $m->assignsubmission_onlinetext_wordlimit = 0; $m->assignsubmission_onlinetext_wordlimit_enabled = 0;
    $m->assignfeedback_comments_enabled = 1; $m->assignfeedback_comments_commentinline = 0; $m->assignfeedback_file_enabled = 1; $m->assignfeedback_editpdf_enabled = 0;
    $m->completion = COMPLETION_TRACKING_AUTOMATIC; $m->completionsubmit = 1;
    if (!empty($it['gradepass'])) { $m->gradepass = $it['gradepass']; $m->completionpassgrade = 1; $m->completionusegrade = 1; }
    return add_moduleinfo($m, $course);
}
function add_rubric($cmid, $name, $levels) {
    $context = context_module::instance($cmid);
    $gm = get_grading_manager($context, 'mod_assign', 'submissions'); $gm->set_active_method('rubric');
    $c = $gm->get_controller('rubric');
    $def = new stdClass(); $def->name = $name.' rubric'; $def->description_editor = ['text'=>'', 'format'=>FORMAT_HTML];
    $def->status = gradingform_controller::DEFINITION_STATUS_READY;
    $crit = []; $k = 1;
    foreach ($levels as $ci => $cr) {
        $lv = []; $j = 1;
        foreach ($cr['levels'] as $l) { $lv['NEWID'.($k*100+$j)] = ['score'=>$l['points'], 'definition'=>$l['label'].': '.$l['text'], 'definitionformat'=>FORMAT_MOODLE]; $j++; }
        $crit['NEWID'.$k] = ['sortorder'=>$k, 'description'=>$cr['criterion'], 'descriptionformat'=>FORMAT_MOODLE, 'levels'=>$lv]; $k++;
    }
    $def->rubric = ['criteria'=>$crit, 'options'=>['sortlevelsasc'=>1,'lockzeropoints'=>1,'alwaysshowdefinition'=>1,'showdescriptionteacher'=>1,'showdescriptionstudent'=>1,'showscoreteacher'=>1,'showscorestudent'=>1,'enableremarks'=>1,'showremarksstudent'=>1]];
    $c->update_definition($def);
}
// quiz question bank (5.x: course-level question bank module)
$qbankctx = null;
function qbank_context() {
    global $course, $qbankctx;
    if ($qbankctx) return $qbankctx;
    if (class_exists('\core_question\local\bank\question_bank_helper')) {
        $cm = \core_question\local\bank\question_bank_helper::get_default_open_instance_system_type($course, true);
        $qbankctx = context_module::instance($cm->id);
    } else { $qbankctx = context_course::instance($course->id); }
    return $qbankctx;
}
function import_gift($file, $catname) {
    global $DB, $course, $DIR;
    $ctx = qbank_context();
    $top = question_get_top_category($ctx->id, true);
    $cat = new stdClass(); $cat->name = $catname; $cat->contextid = $ctx->id; $cat->info = ''; $cat->infoformat = FORMAT_HTML;
    $cat->stamp = make_unique_id_code(); $cat->parent = $top->id; $cat->sortorder = 999;
    $cat->id = $DB->insert_record('question_categories', $cat);
    $tmp = make_request_directory().'/q.gift'; copy("$DIR/$file", $tmp);
    $qf = new qformat_gift(); $qf->setCategory($cat);
    $contexts = new core_question\local\bank\question_edit_contexts($ctx);
    $qf->setContexts($contexts->having_one_edit_tab_cap('import'));
    $qf->setCourse($course); $qf->setFilename($tmp); $qf->setRealfilename('q.gift');
    $qf->setMatchgrades('error'); $qf->setCatfromfile(false); $qf->setContextfromfile(false); $qf->setStoponerror(true);
    ob_start();
    $okp = $qf->importpreprocess() && $qf->importprocess() && $qf->importpostprocess();
    $out = ob_get_clean();
    if (!$okp) throw new Exception("GIFT import failed for $file: ".strip_tags($out));
    return $cat->id;
}
function add_quiz($s, $it) {
    global $course, $DB;
    $m = base($s, 'quiz', $it['name'], '<p>Questions of five types (multiple choice, true/false, matching, short answer, numerical). Explanations are shown after each attempt.</p>');
    $m->timeopen = 0; $m->timeclose = !empty($it['week']) ? due($it['week']) : 0; $m->timelimit = !empty($it['limit']) ? $it['limit'] : 0;
    $m->overduehandling = 'autosubmit'; $m->graceperiod = 0; $m->preferredbehaviour = 'deferredfeedback'; $m->canredoquestions = 0;
    $m->attempts = $it['attempts']; $m->attemptonlast = 0; $m->grademethod = QUIZ_GRADEHIGHEST;
    $m->decimalpoints = 2; $m->questiondecimalpoints = -1; $m->questionsperpage = 1; $m->navmethod = 'free'; $m->shuffleanswers = 1;
    $m->grade = $it['grade']; $m->sumgrades = 0;
    foreach (['attempt','correctness','maxmarks','marks','specificfeedback','generalfeedback','rightanswer','overallfeedback'] as $r) {
        $m->{$r.'during'} = ($r==='attempt' || $r==='maxmarks') ? 1 : 0; $m->{$r.'immediately'} = 1; $m->{$r.'open'} = 1; $m->{$r.'closed'} = 1;
    }
    $m->showuserpicture = 0; $m->showblocks = 0; $m->quizpassword = ''; $m->subnet = ''; $m->browsersecurity = '-'; $m->delay1 = 0; $m->delay2 = 0;
    $m->feedbackboundarycount = 0; $m->feedbackboundaries = []; $m->feedbacktext = [['text'=>'', 'format'=>FORMAT_HTML]];
    $m->completion = COMPLETION_TRACKING_AUTOMATIC;
    if (!empty($it['formative'])) { $m->completionminattempts = 1; $m->completionusegrade = 0; }
    else { $m->gradepass = 60; $m->completionusegrade = 1; $m->completionpassgrade = 1; }
    return add_moduleinfo($m, $course);
}
function fill_quiz($quizrec, $catid) {
    global $DB;
    $qs = $DB->get_records_sql("SELECT q.id FROM {question} q JOIN {question_versions} qv ON qv.questionid = q.id JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid WHERE qbe.questioncategoryid = ? ORDER BY q.id", [$catid]);
    foreach ($qs as $q) { quiz_add_quiz_question($q->id, $quizrec, 0, 1); }
    return count($qs);
}
function add_feedback($s, $it) {
    global $course, $DB;
    $m = base($s, 'feedback', $it['name'], '<p>Anonymous. Your answers help us improve the course.</p>');
    $m->anonymous = 1; $m->email_notification = 0; $m->multiple_submit = 0; $m->autonumbering = 1; $m->site_after_submit = ''; $m->page_after_submit = '';
    $m->page_after_submitformat = FORMAT_HTML; $m->publish_stats = 0; $m->timeopen = 0; $m->timeclose = 0;
    $m->completion = COMPLETION_TRACKING_AUTOMATIC; $m->completionsubmit = 1;
    $cm = add_moduleinfo($m, $course);
    $pos = 1;
    foreach ($it['qs'] as $q) {
        $DB->insert_record('feedback_item', (object)['feedback'=>$cm->instance, 'template'=>0, 'name'=>$q, 'label'=>'q'.$pos, 'presentation'=>'r>>>>>Strongly agree|Agree|Neutral|Disagree|Strongly disagree',
            'typ'=>'multichoice', 'hasvalue'=>1, 'position'=>$pos, 'required'=>1, 'dependitem'=>0, 'dependvalue'=>'', 'options'=>'h']); $pos++;
    }
    foreach ($it['open'] as $q) {
        $DB->insert_record('feedback_item', (object)['feedback'=>$cm->instance, 'template'=>0, 'name'=>$q, 'label'=>'t'.$pos, 'presentation'=>'40|4',
            'typ'=>'textarea', 'hasvalue'=>1, 'position'=>$pos, 'required'=>0, 'dependitem'=>0, 'dependvalue'=>'', 'options'=>'']); $pos++;
    }
    return $cm;
}

// ---------- build all items ----------
foreach ($man['sections'] as $si => $sec) {
    foreach ($sec['items'] as $it) {
        $t = $it['type']; $label = "S$si {$t}: {$it['name']}";
        if ($t === 'h5p' && in_array('h5p', $skip)) continue;
        if ($t === 'quiz' && in_array('quiz', $skip)) continue;
        try {
            switch ($t) {
                case 'page': $cm = add_page($si, $it); break;
                case 'resource': $cm = add_resource($si, $it); break;
                case 'h5p': $cm = add_h5p($si, $it); break;
                case 'forum': $cm = add_forum($si, $it); break;
                case 'choice': $cm = add_choice($si, $it); break;
                case 'feedback': $cm = add_feedback($si, $it); break;
                case 'assign':
                    $cm = add_assign($si, $it);
                    put_in_gradecat('assign', $cm->instance, $it['gcat'] ?? null);
                    if (!empty($it['rubric']) && !in_array('rubric', $skip)) {
                        try { add_rubric($cm->coursemodule, $it['name'], $rubrics[$it['rubric']]); logit(true, "  rubric on {$it['name']}"); }
                        catch (Throwable $e) { logit(false, "  rubric on {$it['name']}", errmsg($e)); }
                    }
                    break;
                case 'quiz':
                    $cm = add_quiz($si, $it);
                    put_in_gradecat('quiz', $cm->instance, $it['gcat'] ?? null);
                    try {
                        $catid = import_gift($it['gift'], $it['cat']);
                        $quizrec = $DB->get_record('quiz', ['id'=>$cm->instance], '*', MUST_EXIST);
                        $n = fill_quiz($quizrec, $catid); logit(true, "  {$it['name']}: $n questions imported and added");
                    } catch (Throwable $e) { logit(false, "  questions for {$it['name']}", errmsg($e)); }
                    break;
            }
            logit(true, $label);
        } catch (Throwable $e) { logit(false, $label, errmsg($e)); }
    }
}
// ---------- participation grade items ----------
if (!in_array('grades', $skip) && !empty($GCAT['Forum participation'])) {
    foreach ($man['forum_participation'] as $n) {
        try { $gi = new grade_item(['courseid'=>$course->id, 'itemtype'=>'manual', 'itemname'=>"Participation M$n (forum)", 'grademax'=>100, 'grademin'=>0, 'categoryid'=>$GCAT['Forum participation']], false); $gi->insert(); }
        catch (Throwable $e) { logit(false, "participation item M$n", errmsg($e)); }
    }
    logit(true, 'Manual participation grade items created');
}
rebuild_course_cache($course->id, true);
grade_regrade_final_grades($course->id);
$fails = array_filter($LOG, function($r){ return !$r[0]; });
echo "\n==== DONE: ".count($LOG)." steps, ".count($fails)." failed ====\nCourse URL: {$CFG->wwwroot}/course/view.php?id={$course->id}\n";
foreach ($fails as $f) echo "FAILED: {$f[1]} - {$f[2]}\n";
