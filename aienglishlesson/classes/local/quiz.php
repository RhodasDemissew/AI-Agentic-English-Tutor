<?php
namespace mod_aienglishlesson\local;
defined('MOODLE_INTERNAL') || die();

class quiz {
    /** Highest attempt limit a teacher can choose; 0 means unlimited. */
    public const MAX_LIMIT = 3;

    /** Attempts remaining, or null when unlimited. */
    public static function attempts_left(int $limit, int $used): ?int {
        return $limit > 0 ? max(0, $limit - $used) : null;
    }

    /** Whether a learner who has used this many attempts may see the correct answers. */
    public static function answers_visible(int $limit, bool $revealfinal, int $used): bool {
        return $used > 0 && (!$revealfinal || $limit < 1 || $used >= $limit);
    }

    /** One learner's position against the lesson's quiz settings. */
    public static function status(\stdClass $version, int $userid): \stdClass {
        global $DB;
        $settings = $DB->get_record('aienglishlesson', ['id' => $version->lessonid], 'id, quizmaxattempts, quizrevealfinal', MUST_EXIST);
        $latest = self::latest((int)$version->id, $userid);
        $limit = (int)$settings->quizmaxattempts;
        $used = $latest ? (int)$latest->attemptno : 0;
        return (object)['limit' => $limit, 'used' => $used, 'left' => self::attempts_left($limit, $used),
            'answersvisible' => self::answers_visible($limit, (bool)$settings->quizrevealfinal, $used)];
    }

    public static function score(array $questions, array $answers): float {
        if (count($questions) < 1 || count($questions) > 10 || count($answers) !== count($questions)) {
            throw new \moodle_exception('invalidquiz', 'aienglishlesson');
        }
        $correct = 0;
        foreach ($questions as $i => $question) {
            if (!isset($answers[$i]) || !is_int($answers[$i]) || $answers[$i] < 0 || $answers[$i] > 3) {
                throw new \moodle_exception('invalidquiz', 'aienglishlesson');
            }
            if ($answers[$i] === $question['correct']) { $correct++; }
        }
        return round($correct * 100.0 / count($questions), 2);
    }

    public static function submit(\stdClass $version, int $userid, array $answers): int {
        global $DB;
        if ($version->status !== 'published') { throw new \moodle_exception('invalidrequest'); }
        $content = lesson::validate($version->content);
        if (empty($content['quiz'])) { throw new \moodle_exception('invalidquiz', 'aienglishlesson'); }
        $score = self::score($content['quiz'], $answers);
        $lock = \core\lock\lock_config::get_lock_factory('mod_aienglishlesson')->get_lock(
            'quiz' . $version->id . '-' . $userid, 10);
        if (!$lock) { throw new \moodle_exception('busy', 'aienglishlesson'); }
        try {
            // Checked inside the lock so two open tabs cannot both use the last attempt.
            $status = self::status($version, $userid);
            if ($status->left === 0) { throw new \moodle_exception('quizattemptsused', 'aienglishlesson'); }
            $tx = $DB->start_delegated_transaction();
            $id = $DB->insert_record('aiel_quizattempts', (object)[
                'lessonid' => $version->lessonid, 'versionid' => $version->id, 'userid' => $userid,
                'attemptno' => $status->used + 1,
                'answers' => json_encode($answers), 'score' => $score, 'timecreated' => time(),
            ]);
            try { assessment::update_grade($version, $userid); }
            catch (\moodle_exception $e) {
                if ($e->errorcode !== 'gradelocked') { throw $e; }
            }
            $tx->allow_commit();
            return $id;
        } finally { $lock->release(); }
    }

    public static function latest(int $versionid, int $userid) {
        global $DB;
        $rows = $DB->get_records('aiel_quizattempts', ['versionid' => $versionid, 'userid' => $userid],
            'attemptno DESC', '*', 0, 1);
        return $rows ? reset($rows) : false;
    }
}
