<?php
// Checks the per-lesson quiz settings in a temporary course, then deletes it. Never calls a provider.
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
if ($CFG->wwwroot !== 'http://localhost:8088') { die('Local development only'); }
// The temporary course should be deleted outright, not copied to the recycle bin.
$CFG->forced_plugin_settings['tool_recyclebin'] = ['categorybinenable' => 0, 'coursebinenable' => 0];
\core\session\manager::set_user(get_admin());
use mod_aienglishlesson\local\quiz;
function verify($ok, $message) { if (!$ok) { throw new Exception('FAIL: ' . $message); } echo "PASS: $message\n"; }
$student = (int)$DB->get_field('user', 'id', ['username' => 'aielstudent'], MUST_EXIST);
$content = ['title' => 'Quiz check', 'focus' => 'reading', 'readable' => true, 'sections' => [], 'quiz' => []];
foreach (\mod_aienglishlesson\local\lesson::KINDS as $kind) {
    $assessed = in_array($kind, \mod_aienglishlesson\local\assessment::SKILLS, true);
    $content['sections'][] = ['kind' => $kind, 'title' => ucfirst($kind), 'body' => 'A complete section.', 'example' => '',
        'practice' => $assessed ? 'Answer this.' : '', 'answer' => $assessed && $kind !== 'speaking' ? 'Reference answer.' : '',
        'feedback' => 'Reference feedback.', 'hint' => '', 'simpler' => '', 'extraexample' => '',
        'audioscript' => $kind === 'listening' ? 'Listen carefully.' : '', 'origin' => 'generated',
        'cards' => $kind === 'vocabulary' ? [['term' => 'term', 'meaning' => 'meaning', 'example' => 'example']] : []];
}
foreach (range(1, 10) as $i) {
    $content['quiz'][] = ['question' => 'Check question ' . $i, 'choices' => ['Right ' . $i, 'Wrong A' . $i, 'Wrong B' . $i, 'Wrong C' . $i],
        'correct' => 0, 'explanation' => 'Secret explanation ' . $i];
}
$course = create_course((object)['fullname' => 'Quiz settings check', 'shortname' => 'AIEL-QUIZ-' . time(), 'category' => 1]);
$add = static function(array $settings) use ($DB, $course, $content) {
    $module = add_moduleinfo((object)($settings + ['modulename' => 'aienglishlesson',
        'module' => $DB->get_field('modules', 'id', ['name' => 'aienglishlesson']), 'name' => 'Quiz check',
        'intro' => '', 'introformat' => FORMAT_HTML, 'gradeband' => 'adult', 'proficiency' => 'A2', 'topic' => '',
        'pagerange' => '', 'duration' => 30, 'instructions' => '', 'section' => 0, 'visible' => 1, 'cmidnumber' => '']), $course);
    $id = $DB->insert_record('aiel_versions', (object)['lessonid' => $module->instance, 'status' => 'published',
        'content' => json_encode($content), 'timecreated' => time(), 'timemodified' => time()]);
    return [$module, $DB->get_record('aiel_versions', ['id' => $id])];
};
$refused = static function($version, $student, $answers) {
    try { quiz::submit($version, $student, $answers); return false; }
    catch (moodle_exception $e) { return $e->errorcode === 'quizattemptsused'; }
};
try {
    $wrong = array_fill(0, 10, 1); $right = array_fill(0, 10, 0);
    [$module, $version] = $add([]);
    $row = $DB->get_record('aienglishlesson', ['id' => $module->instance]);
    verify((int)$row->quizmaxattempts === 0 && (int)$row->quizrevealfinal === 0, 'Defaults keep unlimited attempts and answers after each attempt');
    foreach (range(1, 5) as $i) { quiz::submit($version, $student, $wrong); }
    verify((int)quiz::latest($version->id, $student)->attemptno === 5, 'Unlimited lesson accepts five attempts');

    [$limited, $version] = $add(['quizmaxattempts' => 2, 'quizrevealfinal' => 1]);
    quiz::submit($version, $student, $wrong);
    verify(quiz::status($version, $student) == (object)['limit' => 2, 'used' => 1, 'left' => 1, 'answersvisible' => false],
        'After attempt 1 of 2 the answers stay hidden');
    quiz::submit($version, $student, $right);
    verify(quiz::status($version, $student) == (object)['limit' => 2, 'used' => 2, 'left' => 0, 'answersvisible' => true],
        'After the last attempt the answers appear');
    verify($refused($version, $student, $wrong), 'A third attempt is refused on the server');
    verify($DB->count_records('aiel_quizattempts', ['versionid' => $version->id]) === 2 &&
        (float)quiz::latest($version->id, $student)->score === 100.0, 'The refused attempt saves nothing and keeps the score');

    $row = $DB->get_record('aienglishlesson', ['id' => $limited->instance]);
    $row->instance = $row->id; $row->coursemodule = $limited->coursemodule; $row->quizmaxattempts = 0;
    aienglishlesson_update_instance($row);
    $row = $DB->get_record('aienglishlesson', ['id' => $limited->instance]);
    verify((int)$row->quizmaxattempts === 0 && (int)$row->quizrevealfinal === 0, 'Switching to unlimited clears the last-attempt choice');
    $row->instance = $row->id; $row->coursemodule = $limited->coursemodule; $row->quizmaxattempts = 99; $row->quizrevealfinal = 1;
    aienglishlesson_update_instance($row);
    verify((int)$DB->get_field('aienglishlesson', 'quizmaxattempts', ['id' => $row->id]) === 3, 'An out-of-range limit is reduced to three');

    $bc = new backup_controller(backup::TYPE_1ACTIVITY, $limited->coursemodule, backup::FORMAT_MOODLE,
        backup::INTERACTIVE_NO, backup::MODE_GENERAL, get_admin()->id);
    $bc->get_plan()->get_setting('users')->set_value(false);
    $bc->execute_plan();
    $file = $bc->get_results()['backup_destination'];
    $restore = static function(bool $old) use ($CFG, $DB, $course, $file) {
        $folder = restore_controller::get_tempdir_name($course->id, get_admin()->id);
        $path = $CFG->tempdir . '/backup/' . $folder;
        get_file_packer('application/vnd.moodle.backup')->extract_to_pathname($file, $path);
        if ($old) {
            foreach (glob($path . '/activities/*/aienglishlesson.xml') as $xml) {
                file_put_contents($xml, preg_replace('~\s*<(quizmaxattempts|quizrevealfinal)>.*?</\1>~', '', file_get_contents($xml), -1, $count));
                if ($count !== 2) { throw new Exception('Settings missing from the backup'); }
            }
        }
        $rc = new restore_controller($folder, $course->id, backup::INTERACTIVE_NO, backup::MODE_GENERAL, get_admin()->id, backup::TARGET_CURRENT_ADDING);
        if (!$rc->execute_precheck()) { throw new Exception('Restore precheck failed'); }
        $rc->execute_plan(); $rc->destroy();
        return $DB->get_record_sql('SELECT * FROM {aienglishlesson} WHERE course = ? ORDER BY id DESC', [$course->id], IGNORE_MULTIPLE);
    };
    $restored = $restore(false);
    verify((int)$restored->quizmaxattempts === 3 && (int)$restored->quizrevealfinal === 1, 'Backup and restore keep both settings');
    $restored = $restore(true);
    verify((int)$restored->quizmaxattempts === 0 && (int)$restored->quizrevealfinal === 0, 'A backup from an older release restores as unlimited');
    $bc->destroy();
} finally {
    delete_course($course, false);
}
echo "Quiz settings checks passed\n";
