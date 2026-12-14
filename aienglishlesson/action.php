<?php
require_once('../../config.php');
require_once($CFG->libdir . '/completionlib.php');
$id = required_param('id', PARAM_INT);
$action = required_param('action', PARAM_ALPHA);
$cm = get_coursemodule_from_id('aienglishlesson', $id, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/aienglishlesson:view', $context);
if (!data_submitted()) { throw new moodle_exception('invalidrequest'); }
require_sesskey();
$back = new moodle_url('/mod/aienglishlesson/view.php', ['id' => $id]);
if ($action === 'correctsubject') {
    require_capability('mod/aienglishlesson:manage', $context);
    $versionid = required_param('version', PARAM_INT);
    $version = $DB->get_record('aiel_versions', ['id' => $versionid, 'lessonid' => $cm->instance,
        'status' => 'draft'], '*', MUST_EXIST);
    $content = \mod_aienglishlesson\local\lesson::validate($version->content);
    if (!\mod_aienglishlesson\local\lesson::is_v2($content)) { throw new moodle_exception('invalidrequest'); }
    $subject = trim(required_param('subject', PARAM_TEXT));
    if ($subject === '' || core_text::strlen($subject) > 100) { throw new moodle_exception('invalidrequest'); }
    $activity = $DB->get_record('aienglishlesson', ['id' => $cm->instance], '*', MUST_EXIST);
    $activity->subjectoverride = \mod_aienglishlesson\local\subjects::canonical($subject);
    $activity->timemodified = max(time(), $activity->timemodified + 1);
    $DB->update_record('aienglishlesson', $activity);
    $jobid = \mod_aienglishlesson\local\jobs::queue((int)$cm->instance);
    if (\mod_aienglishlesson\local\jobs::direct()) {
        redirect(new moodle_url('/mod/aienglishlesson/preparegeneration.php', ['id' => $id, 'job' => $jobid]));
    }
} else if ($action === 'generate' || $action === 'resume') {
    require_capability('mod/aienglishlesson:manage', $context);
    if ($action === 'generate') {
        $subject = trim(optional_param('subject', '', PARAM_TEXT));
        if (core_text::strlen($subject) > 100) { throw new moodle_exception('invalidrequest'); }
        $subject = \mod_aienglishlesson\local\subjects::canonical($subject);
        $activity = $DB->get_record('aienglishlesson', ['id' => $cm->instance], '*', MUST_EXIST);
        if ($subject !== (string)$activity->subjectoverride) {
            $activity->subjectoverride = $subject;
            $activity->timemodified = max(time(), $activity->timemodified + 1);
            $DB->update_record('aienglishlesson', $activity);
        }
    }
    $jobid = \mod_aienglishlesson\local\jobs::queue((int)$cm->instance, $action === 'resume');
    if (\mod_aienglishlesson\local\jobs::direct()) {
        redirect(new moodle_url('/mod/aienglishlesson/preparegeneration.php', ['id' => $id, 'job' => $jobid]));
    }
} else if ($action === 'uploadaudio') {
    require_capability('mod/aienglishlesson:manage', $context);
    $versionid = required_param('version', PARAM_INT);
    $v = $DB->get_record('aiel_versions', ['id' => $versionid, 'lessonid' => $cm->instance, 'status' => 'draft'], '*', MUST_EXIST);
    $section = required_param('section', PARAM_INT);
    \mod_aienglishlesson\local\audio::upload($v, $section, $_FILES['lessonaudio'] ?? []);
    $back->params(['version' => $versionid, 'section' => $section]);
} else if ($action === 'audio') {
    require_capability('mod/aienglishlesson:manage', $context);
    $versionid = required_param('version', PARAM_INT);
    $lock = \core\lock\lock_config::get_lock_factory('mod_aienglishlesson')->get_lock('lesson' . $cm->instance, 10);
    if (!$lock) { throw new moodle_exception('busy', 'aienglishlesson'); }
    try {
        $v = $DB->get_record('aiel_versions', ['id' => $versionid, 'lessonid' => $cm->instance, 'status' => 'draft'], '*', MUST_EXIST);
        \mod_aienglishlesson\local\audio::queue($versionid);
    } finally { $lock->release(); }
    $back->param('version', $versionid);
} else if ($action === 'publish') {
    require_capability('mod/aienglishlesson:manage', $context);
    $versionid = required_param('version', PARAM_INT);
    $lock = \core\lock\lock_config::get_lock_factory('mod_aienglishlesson')->get_lock('lesson' . $cm->instance, 10);
    if (!$lock) { throw new moodle_exception('busy', 'aienglishlesson'); }
    try {
        $v = $DB->get_record('aiel_versions', ['id' => $versionid, 'lessonid' => $cm->instance, 'status' => 'draft'], '*', MUST_EXIST);
        if ($v->timemodified != required_param('modified', PARAM_INT)) { throw new moodle_exception('editconflict', 'aienglishlesson'); }
        $publishcontent = \mod_aienglishlesson\local\lesson::validate($v->content);
        if (\mod_aienglishlesson\local\lesson::is_v2($publishcontent) &&
                \mod_aienglishlesson\local\lesson::quiz_ready_v2($publishcontent['quiz'] ?? null) !== null) {
            throw new moodle_exception('quizrequired', 'aienglishlesson');
        }
        if (\mod_aienglishlesson\local\lesson::is_v2($publishcontent) && $publishcontent['formula_warning'] &&
                !optional_param('formulaack', 0, PARAM_BOOL)) { throw new moodle_exception('invalidrequest'); }
        if (!\mod_aienglishlesson\local\audio::ready($v, $context)) { throw new moodle_exception('notready', 'aienglishlesson'); }
        $tx = $DB->start_delegated_transaction();
        $DB->set_field('aiel_versions', 'status', 'draft', ['lessonid' => $cm->instance, 'status' => 'published']);
        $v->status = 'published'; $v->timemodified = time(); $DB->update_record('aiel_versions', $v);
        $tx->allow_commit();
    } finally { $lock->release(); }
} else if ($action === 'submit' || $action === 'clearresponse') {
    if (isguestuser() || !is_enrolled($context, $USER, '', true)) { throw new required_capability_exception($context, 'mod/aienglishlesson:view', 'nopermissions', ''); }
    $versionid = required_param('version', PARAM_INT);
    $section = required_param('section', PARAM_INT);
    $v = $DB->get_record('aiel_versions', ['id' => $versionid, 'lessonid' => $cm->instance, 'status' => 'published'], '*', MUST_EXIST);
    if ($action === 'submit') {
        $ajax = optional_param('ajax', 0, PARAM_BOOL);
        $answer = required_param('response', PARAM_RAW_TRIMMED);
        try {
            $attemptid = \mod_aienglishlesson\local\responses::save($v, $section, $USER->id,
                $answer, $_FILES['recording'] ?? null, $_FILES['answerimage'] ?? null);
        } catch (moodle_exception $e) {
            $errorcode = $e->errorcode ?? '';
            if (!in_array($errorcode, ['emptyresponse', 'recordingrequired', 'recordingerror',
                    'speakingimageerror', 'imageerror'], true)) { throw $e; }
            if ($ajax) {
                http_response_code(422);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'field' => in_array($errorcode,
                    ['recordingrequired', 'recordingerror', 'speakingimageerror'], true) ? 'recording' : 'answer',
                    'message' => get_string($errorcode, 'aienglishlesson')]);
                exit;
            }
            $SESSION->aiel_formerror = ['version' => $versionid, 'section' => $section,
                'code' => $errorcode, 'response' => $answer];
            $back->params(['section' => $section, 'version' => $versionid]);
            $back->set_anchor('aiel-practice');
            redirect($back);
        }
        if (\mod_aienglishlesson\local\assessment::enabled()) {
            \core\session\manager::write_close();
            \core_php_time_limit::raise(180);
            \mod_aienglishlesson\local\assessment::evaluate($attemptid);
        }
        if ($ajax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'attemptid' => $attemptid]);
            exit;
        }
    } else {
        \mod_aienglishlesson\local\assessment::clear_latest($context, $versionid, $USER->id, $section);
    }
    $back->params(['section' => $section, 'version' => $versionid]);
    $back->set_anchor('aiel-practice');
} else if ($action === 'progress') {
    if (isguestuser() || !is_enrolled($context, $USER, '', true)) { throw new required_capability_exception($context, 'mod/aienglishlesson:view', 'nopermissions', ''); }
    $versionid = required_param('version', PARAM_INT);
    $section = required_param('section', PARAM_INT);
    $v = $DB->get_record('aiel_versions', ['id' => $versionid, 'lessonid' => $cm->instance, 'status' => 'published'], '*', MUST_EXIST);
    $content = \mod_aienglishlesson\local\lesson::validate($v->content);
    if ($section < 0 || $section >= count($content['sections'])) { throw new moodle_exception('invalidrequest'); }
    $lock = \core\lock\lock_config::get_lock_factory('mod_aienglishlesson')->get_lock('progress' . $versionid . '-' . $USER->id, 10);
    if (!$lock) { throw new moodle_exception('busy', 'aienglishlesson'); }
    try {
        $record = ['versionid' => $versionid, 'userid' => $USER->id, 'sectionno' => $section];
        if (!$DB->record_exists('aiel_progress', $record)) {
            $DB->insert_record('aiel_progress', (object)($record + ['lessonid' => $cm->instance, 'timemodified' => time()]));
        }
    } finally { $lock->release(); }
    if ($section === count($content['sections']) - 1) {
        // After the recap: practice games first (when the lesson has them), then the quiz.
        if (!empty($content['activities'])) {
            redirect(new moodle_url('/mod/aienglishlesson/practice.php', ['id' => $id, 'version' => $versionid]));
        }
        if (isset($content['quiz'])) {
            redirect(new moodle_url('/mod/aienglishlesson/quiz.php', ['id' => $id, 'version' => $versionid]));
        }
    }
    $back->param('section', min($section + 1, count($content['sections']) - 1));
} else { throw new moodle_exception('invalidrequest'); }
redirect($back);
