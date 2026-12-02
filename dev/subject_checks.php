<?php
/** Standalone regression checks for the versioned lesson and strand grading logic. */
define('MOODLE_INTERNAL', true);
class moodle_exception extends Exception {
    public function __construct(string $errorcode, string $module = '') { parent::__construct($errorcode); }
}
class context {}
define('FORMAT_HTML', 1);
function s(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function format_text(string $text, int $format, array $options): string { return $text; }
require_once(__DIR__ . '/../aienglishlesson/classes/local/subjects.php');
require_once(__DIR__ . '/../aienglishlesson/classes/local/lesson.php');
require_once(__DIR__ . '/../aienglishlesson/classes/local/assessment.php');
require_once(__DIR__ . '/../aienglishlesson/classes/local/progress.php');
require_once(__DIR__ . '/../aienglishlesson/classes/local/math.php');
require_once(__DIR__ . '/../aienglishlesson/classes/local/provider.php');
require_once(__DIR__ . '/../aienglishlesson/classes/local/gemini.php');

use mod_aienglishlesson\local\assessment;
use mod_aienglishlesson\local\lesson;
use mod_aienglishlesson\local\subjects;
use mod_aienglishlesson\local\progress;

function check(bool $condition, string $name): void {
    if (!$condition) { throw new RuntimeException($name); }
}

$cases = subjects::PRESETS + ['Physics' => ['Physical concepts', 'Calculation', 'Experimental evidence', 'Explanation']];
foreach ($cases as $subject => $names) {
    $strands = [];
    $sections = [];
    foreach ($names as $i => $name) {
        $id = subjects::strand_id($i);
        $strands[] = ['id' => $id, 'name' => $name, 'rubric' => 'Assess ' . $name,
            'practical' => subjects::is_practical($name)];
        $sections[] = ['kind' => 'assessment', 'title' => $name, 'body' => 'Study the worked material.',
            'example' => '', 'practice' => 'Explain your work.', 'answer' => 'A reasoned answer.',
            'feedback' => '', 'hint' => '', 'simpler' => '', 'extraexample' => '', 'audioscript' => '',
            'origin' => 'generated', 'cards' => [], 'strand' => $id];
    }
    $base = ['title' => 'A lesson', 'body' => 'Some teaching content.', 'example' => '', 'practice' => '',
        'answer' => '', 'feedback' => '', 'hint' => '', 'simpler' => '', 'extraexample' => '',
        'audioscript' => '', 'origin' => 'generated', 'cards' => [], 'strand' => ''];
    array_unshift($sections, array_replace($base, ['kind' => 'objectives']));
    $sections[] = array_replace($base, ['kind' => 'recap']);
    $content = lesson::validate(json_encode(['schema_version' => 2, 'title' => 'A lesson',
        'subject' => $subject, 'strands' => $strands, 'sections' => $sections,
        'readable' => true, 'formula_warning' => false], JSON_UNESCAPED_UNICODE));
    $assembled = \mod_aienglishlesson\local\gemini::assemble((object)['name' => 'A lesson'],
        ['generationlayout' => 3, 'plan' => ['subject' => $subject, 'strands' => $strands,
            'formula_warning' => false], 'sections' => $sections]);
    check($assembled === $content, $subject . ' assembly');
    $broken = $content;
    $broken['sections'][1]['practice'] = '';
    try {
        lesson::validate(json_encode($broken, JSON_UNESCAPED_UNICODE));
        throw new RuntimeException($subject . ' accepted a missing task');
    } catch (moodle_exception $e) {}
    $broken = $content;
    $broken['sections'][1]['body'] = 'Compute \\(x^2 + 1\\) exactly.';
    $roundtrip = lesson::validate(json_encode($broken, JSON_UNESCAPED_UNICODE));
    check($roundtrip['sections'][1]['body'] === $broken['sections'][1]['body'], $subject . ' formula roundtrip');
    check(count($content['strands']) === count($names), $subject . ' strands');
    check(count(array_filter($sections, static function($s) { return $s['kind'] === 'assessment'; })) === count($names),
        $subject . ' tasks');
    $attempts = [];
    foreach ($names as $i => $name) {
        $attempts[] = (object)['sectionno' => $i + 1, 'timeapproved' => 0, 'aistatus' => 'succeeded',
            'aiscore' => 80, 'teacherscore' => null];
    }
    $scores = assessment::skill_scores($content, $attempts);
    $haspractical = count(array_filter($strands, static function($s) { return $s['practical']; })) > 0;
    check((assessment::grade_from_attempts($content, $attempts) === null) === $haspractical,
        $subject . ' practical approval');
    foreach ($attempts as $attempt) {
        $attempt->timeapproved = 1;
        $attempt->teacherscore = 80;
    }
    check(assessment::grade_from_attempts($content, $attempts) === 80.0, $subject . ' grade');
    $summary = progress::build($content, range(0, count($sections) - 1),
        assessment::skill_scores($content, $attempts), null, null, 80);
    check($summary['complete'], $subject . ' progress');
}
$legacy = ['sections' => [['kind' => 'reading'], ['kind' => 'listening'],
    ['kind' => 'speaking'], ['kind' => 'writing']]];
$legacyattempts = [];
foreach (range(0, 3) as $i) {
    $legacyattempts[] = (object)['sectionno' => $i, 'timeapproved' => 1,
        'teacherscore' => 75, 'aistatus' => 'none'];
}
check(assessment::grade_from_attempts($legacy, $legacyattempts) === 75.0, 'legacy score');
check(\mod_aienglishlesson\local\math::render('\\(x^2\\) <script>', new context()) ===
    '\\(x^2\\) &lt;script&gt;', 'formula fallback and escaping');
echo "Subject checks passed.\n";
