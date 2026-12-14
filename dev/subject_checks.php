<?php
/** Standalone regression checks for the versioned lesson and strand grading logic. */
define('MOODLE_INTERNAL', true);
define('DAYSECS', 86400);
class moodle_exception extends Exception {
    public function __construct(string $errorcode, string $module = '') { parent::__construct($errorcode); }
}
class context {}
define('FORMAT_HTML', 1);
function s(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function format_text(string $text, int $format, array $options): string { return $text; }
require_once(__DIR__ . '/../aienglishlesson/classes/local/subjects.php');
require_once(__DIR__ . '/../aienglishlesson/classes/local/adaptive.php');
require_once(__DIR__ . '/../aienglishlesson/classes/local/lesson.php');
require_once(__DIR__ . '/../aienglishlesson/classes/local/assessment.php');
require_once(__DIR__ . '/../aienglishlesson/classes/local/progress.php');
require_once(__DIR__ . '/../aienglishlesson/classes/local/math.php');
require_once(__DIR__ . '/../aienglishlesson/classes/local/provider.php');
require_once(__DIR__ . '/../aienglishlesson/classes/local/provider_error.php');
require_once(__DIR__ . '/../aienglishlesson/classes/local/gemini.php');
require_once(__DIR__ . '/../aienglishlesson/classes/local/jobs.php');

use mod_aienglishlesson\local\assessment;
use mod_aienglishlesson\local\lesson;
use mod_aienglishlesson\local\subjects;
use mod_aienglishlesson\local\progress;
use mod_aienglishlesson\local\adaptive;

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
    array_splice($sections, 1, 0, [array_replace($base, ['kind' => 'explanation'])]);
    $sections[] = array_replace($base, ['kind' => 'recap']);
    $content = lesson::validate(json_encode(['schema_version' => 2, 'title' => 'A lesson',
        'subject' => $subject, 'strands' => $strands, 'sections' => $sections,
        'readable' => true, 'formula_warning' => false], JSON_UNESCAPED_UNICODE));
    $assembled = \mod_aienglishlesson\local\gemini::assemble((object)['name' => 'A lesson'],
        ['generationlayout' => 3, 'plan' => ['subject' => $subject, 'strands' => $strands,
            'formula_warning' => false], 'sections' => $sections]);
    check($assembled === $content, $subject . ' assembly');
    $broken = $content;
    $broken['sections'][2]['practice'] = '';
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
        $attempts[] = (object)['sectionno' => $i + 2, 'timeapproved' => 0, 'aistatus' => 'succeeded',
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
    '<span class="nolink">\\(x^2\\) &lt;script&gt;</span>', 'formula fallback and escaping');
check(\mod_aienglishlesson\local\math::plain("## **Force**\n- Calculate \\(F = ma\\)\n`units`") ===
    "Force\nCalculate \\(F = ma\\)\nunits", 'Markdown markers hidden without changing formulas');
check(\mod_aienglishlesson\local\math::plain('C# and \\(x**2\\)') === 'C# and \\(x**2\\)',
    'subject names and formula symbols retained');
$markedplan = adaptive::plan(['subject' => 'Mathematics', 'teaching' => [
    ['kind' => 'workedexample', 'title' => '## **Equations**']]], '', false);
check($markedplan['outline'][1]['title'] === 'Equations', 'generated outline title cleaned');
$markedmap = adaptive::collect($markedplan, [], ['sections' => [[
    'kind' => 'workedexample', 'slot' => 'slot1', 'title' => '## **Equations**',
    'body' => 'Use **balance** with \\(x^2\\).', 'example' => '`x = 2`']]]);
check($markedmap['slot1']['title'] === 'Equations' &&
    $markedmap['slot1']['body'] === 'Use balance with \\(x^2\\).' &&
    $markedmap['slot1']['example'] === 'x = 2', 'generated section fields cleaned');

$plan = adaptive::plan(['subject' => 'Science', 'teaching' => [
    ['kind' => 'explanation', 'title' => 'Cells'], ['kind' => 'investigation', 'title' => 'Microscopes']]], '', true);
check($plan['formula_warning'], 'formula warning retained');
$emptyplan = adaptive::plan([], '', false);
check($emptyplan['subject'] === 'General studies', 'subject fallback');
$selectedplan = adaptive::plan(['subject' => 'English', 'teaching' => [
    ['kind' => 'workedexample', 'title' => 'Solving equations']]], 'Mathematics', false);
check($selectedplan['subject'] === 'Mathematics' &&
    $selectedplan['strands'][0]['name'] === 'Conceptual understanding',
    'teacher-selected subject takes precedence over detection');
$explanation = ['kind' => 'explanation', 'slot' => 'slot1', 'title' => 'Cells', 'body' => 'Cells are living units.'];
$assessment = ['kind' => 'assessment', 'strand' => 'strand2', 'title' => 'Inquiry/investigation',
    'body' => 'Use the cell facts above.', 'practice' => 'Explain a cell observation.',
    'answer' => 'A supported observation.'];
$map = adaptive::collect($plan, [], ['sections' => [$assessment, ['kind' => 'unknown'], $explanation,
    $assessment, ['kind' => 'assessment', 'strand' => 'strand3', 'title' => 'Data & evidence', 'body' => 'Data.']]]);
check(count($map) === 2, 'reordered duplicate and incomplete sections are salvaged');
$map = adaptive::collect($plan, $map, ['sections' => [$explanation]]);
check(count($map) === 2, 'duplicate teaching section ignored');
check(count(adaptive::missing($plan, $map)) > 0, 'missing slots identified');
$short = adaptive::assemble((object)['name' => 'Cells'], ['plan' => $plan, 'sectionmap' => $map]);
check(count($short['sections']) === 2 && count($short['strands']) === 1, 'one-task lesson accepted');
check($short['strands'][0]['id'] === 'strand1' && $short['strands'][0]['name'] === 'Inquiry/investigation',
    'missing strands removed and surviving ID compacted');
check(assessment::grade_from_attempts($short, [(object)['sectionno' => 1, 'timeapproved' => 0,
    'aistatus' => 'succeeded', 'aiscore' => 80, 'teacherscore' => null]]) === 80.0, 'available strand graded');
foreach ([[[], 'lessonteaching'], [['slot1' => $map['slot1']], 'lessonassessment']] as [$incomplete, $reason]) {
    try {
        adaptive::assemble((object)['name' => 'Cells'], ['plan' => $plan, 'sectionmap' => $incomplete]);
        throw new RuntimeException('incomplete lesson accepted');
    } catch (\mod_aienglishlesson\local\provider_error $e) {
        check($e->getMessage() === $reason, 'specific minimum failure');
    }
}
$englishplan = adaptive::plan(['subject' => 'English', 'teaching' => [
    ['kind' => 'reading', 'title' => 'A passage']]], '', false);
$englishmap = adaptive::collect($englishplan, [], ['sections' => [
    ['kind' => 'reading', 'title' => 'A passage', 'body' => 'A short passage.'],
    ['kind' => 'assessment', 'strand' => 'strand1', 'title' => 'Reading', 'body' => 'Read the passage.',
        'practice' => 'Summarise it.', 'answer' => 'A clear summary.']]]);
$english = adaptive::assemble((object)['name' => 'Reading'], ['plan' => $englishplan, 'sectionmap' => $englishmap]);
check(count($english['strands']) === 1 && $english['strands'][0]['name'] === 'Reading', 'English omitted skills');
$safetyplan = adaptive::plan(['subject' => 'Science', 'teaching' => [
    ['kind' => 'explanation', 'title' => 'Lab rules']]], '', false);
$safetymap = adaptive::collect($safetyplan, [], ['sections' => [
    ['kind' => 'explanation', 'title' => 'Lab rules', 'body' => 'Wear goggles.'],
    ['kind' => 'assessment', 'strand' => 'strand6', 'title' => 'Lab collaboration/safety',
        'body' => 'Follow the lab rules.', 'practice' => 'Demonstrate safe work.',
        'answer' => 'The teacher verifies the demonstration.']]]);
$safety = adaptive::assemble((object)['name' => 'Lab'], ['plan' => $safetyplan, 'sectionmap' => $safetymap]);
check($safety['strands'][0]['practical'], 'practical strand retained');
check(assessment::grade_from_attempts($safety, [(object)['sectionno' => 1, 'timeapproved' => 0,
    'aistatus' => 'succeeded', 'aiscore' => 80, 'teacherscore' => null]]) === null,
    'practical score requires approval');
$quiz = [];
for ($i = 0; $i < 3; $i++) {
    $quiz[] = ['question' => 'Question ' . $i, 'choices' => ['A', 'B', 'C', 'D'],
        'correct' => $i, 'explanation' => 'Explanation'];
}
check(lesson::quiz_problem_v2($quiz) === null, 'short quiz valid for new lesson');
check(lesson::quiz_ready_v2($quiz) === 'quizcount', 'short draft cannot be published');
check(count(lesson::validate(json_encode($english + ['quiz' => $quiz]))['quiz']) === 3,
    'previously published short quiz still validates');
check(lesson::quiz_problem($quiz) === 'quizcount', 'legacy quiz remains ten questions');
require_once(__DIR__ . '/../aienglishlesson/classes/local/quiz.php');
check(\mod_aienglishlesson\local\quiz::score($quiz, [0, 1, 3]) === 66.67, 'short quiz percentage');
$ten = [];
for ($i = 0; $i < 10; $i++) {
    $ten[] = ['question' => 'Question ' . $i, 'choices' => ['A', 'B', 'C', 'D'],
        'correct' => $i % 4, 'explanation' => 'Explanation'];
}
check(lesson::quiz_ready_v2($ten) === null, 'ten distinct questions ready');
$duplicate = $ten;
$duplicate[9] = $duplicate[0];
check(lesson::quiz_ready_v2($duplicate) === 'quizduplicate', 'duplicate question blocks publication');
$malformed = $ten;
$malformed[9]['choices'] = ['A', 'A', 'C', 'D'];
check(lesson::quiz_ready_v2($malformed) === 'quizchoices', 'malformed question blocks publication');
check(count(lesson::repair_quiz($duplicate)) === 9 && count(lesson::repair_quiz($malformed)) === 9,
    'valid questions survive duplicate and malformed output');
check(\mod_aienglishlesson\local\math::heading('reading') === 'Reading' &&
    \mod_aienglishlesson\local\math::heading('**listening**') === 'Listening',
    'display labels gain an initial capital');
foreach (['speaking', 'grammar', 'vocabulary', 'writing', 'assessment'] as $label) {
    check(\mod_aienglishlesson\local\math::heading($label) === ucfirst($label),
        $label . ' display capitalization');
}
check(str_contains(\mod_aienglishlesson\local\math::render('Reading \\(x^2\\)', new context()),
    '<span class="nolink">Reading \\(x^2\\)</span>'), 'text protected from auto-linking with formula intact');
check(str_contains(\mod_aienglishlesson\local\math::render('Assessment \\[E=mc^2\\]', new context()),
    '<span class="nolink">Assessment \\[E=mc^2\\]</span>'),
    'display formula source remains visible if rendering fails');
$quizmock = new class extends \mod_aienglishlesson\local\gemini {
    public array $batches = [];
    public array $prompts = [];
    protected function config(): \stdClass {
        return (object)['provider' => 'gemini', 'model' => 'gemini-3.5-flash-lite'];
    }
    protected function request(string $method, string $path, ?array $body = null, int $maxbytes = 1000000,
            int $maxattempts = 3, int $timeout = 0): array {
        $this->prompts[] = $body['contents'][0]['parts'][0]['text'];
        $batch = array_shift($this->batches);
        return ['candidates' => [['finishReason' => 'STOP', 'content' =>
            ['parts' => [['text' => json_encode(['quiz' => $batch])]]]]]];
    }
};
$quizmock->batches = [array_merge(array_slice($ten, 0, 5), [$ten[0], $malformed[9]]), array_slice($ten, 5)];
$quizpartial = ['generationlayout' => 4, 'plan' => $englishplan, 'sectionmap' => $englishmap, 'quiz' => []];
$quizactivity = (object)['id' => 1, 'name' => 'Reading', 'gradeband' => 'G9', 'topic' => '',
    'duration' => 60, 'instructions' => '', 'pagerange' => ''];
$firstquiz = $quizmock->generate_stage($quizactivity, [], 4, $quizpartial);
check(count($firstquiz['quiz']) === 5, 'first quiz batch retains valid questions');
$quizpartial['quiz'] = $firstquiz['quiz'];
$secondquiz = $quizmock->generate_stage($quizactivity, [], 4, $quizpartial);
check(count($secondquiz['quiz']) === 10 && str_contains($quizmock->prompts[1], 'Create 5 distinct'),
    'second quiz request fills only missing questions');
$quizpartial['quiz'] = $secondquiz['quiz'];
check(count(\mod_aienglishlesson\local\gemini::assemble($quizactivity, $quizpartial)['quiz']) === 10,
    'ten-question adaptive lesson assembles');
check(\mod_aienglishlesson\local\jobs::restart_required(['generationlayout' => 3, 'providerid' => 'gemini']),
    'strict unfinished job restarts');
check(!\mod_aienglishlesson\local\jobs::restart_required(['generationlayout' => 4, 'providerid' => 'gemini']),
    'adaptive unfinished job resumes');
echo "Subject checks passed.\n";
