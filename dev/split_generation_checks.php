<?php
namespace {
    define('MOODLE_INTERNAL', true);
    define('DAYSECS', 86400);
    function get_config($component, $name = null) {
        return (object)['provider' => 'gemini', 'eligible' => 1, 'freeonly' => 1,
            'apikey' => 'FICTIONAL', 'model' => 'gemini-3.5-flash-lite'];
    }
}
namespace mod_aienglishlesson\local {
    class source_files {
        public static function parts(array $files, string $pagerange): array {
            return [['text' => 'Fixture source file']];
        }
    }
}
namespace {
    require_once __DIR__ . '/../aienglishlesson/classes/local/provider.php';
    require_once __DIR__ . '/../aienglishlesson/classes/local/provider_error.php';
    require_once __DIR__ . '/../aienglishlesson/classes/local/gemini.php';
    require_once __DIR__ . '/../aienglishlesson/classes/local/jobs.php';
    require_once __DIR__ . '/../aienglishlesson/classes/local/lesson.php';
    $section = static function(string $kind): array {
        return ['kind' => $kind, 'title' => ucfirst($kind), 'body' => 'A lesson about cities.',
            'example' => '', 'practice' => 'Explain the idea.', 'answer' => 'The city has roads.',
            'feedback' => '', 'hint' => '', 'simpler' => '', 'extraexample' => '',
            'audioscript' => in_array($kind, ['listening', 'speaking'], true) ? 'The city has roads and homes.' : '',
            'origin' => 'generated', 'cards' => $kind === 'vocabulary' ?
                [['term' => 'urban', 'meaning' => 'related to a city', 'example' => 'Urban areas have roads.']] : []];
    };
    $all = array_map($section, \mod_aienglishlesson\local\lesson::KINDS);
    $quiz = array_map(static function(int $i): array {
        return ['question' => 'Question ' . $i, 'choices' => ['A', 'B', 'C', 'D'],
            'correct' => $i % 4, 'explanation' => 'The lesson explains this.'];
    }, range(1, 10));
    $mock = new class($all, $quiz) extends \mod_aienglishlesson\local\gemini {
        public array $requests = [];
        public array $paths = [];
        public bool $malformed = false;
        public bool $formatting = false;
        public bool $invalidjson = false;
        public function __construct(private array $all, private array $quiz) {}
        protected function request(string $method, string $path, ?array $body = null, int $maxbytes = 1000000,
                int $maxattempts = 3, int $timeout = 0): array {
            $this->requests[] = $body;
            $this->paths[] = $path;
            $parts = $body['contents'][0]['parts'];
            $prompt = end($parts)['text'];
            if (str_contains($prompt, 'Repair the following AI-generated lesson JSON')) {
                $text = json_encode(['readable' => true, 'sections' => array_slice($this->all, 0, 2)]);
                return ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => $text]]]]]];
            }
            if ($this->invalidjson) {
                $text = '{"readable":true,"sections": [';
                return ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => $text]]]]]];
            }
            $groups = [
                'objectives, warmup' => array_slice($this->all, 0, 2),
                'vocabulary, explanation, workedexample' => array_slice($this->all, 2, 3),
                'reading, listening' => array_slice($this->all, 5, 2),
                'speaking, writing, recap' => array_slice($this->all, 7, 3),
            ];
            $result = ['quiz' => $this->quiz];
            if ($this->malformed) { $result = ['sections' => []]; }
            foreach ($this->malformed ? [] : $groups as $kinds => $sections) {
                if (str_contains($prompt, 'kinds in order: ' . $kinds)) {
                    $result = ['readable' => true, 'sections' => $sections]; break;
                }
            }
            if ($this->formatting && isset($result['sections'])) {
                $result['extra'] = 'ignored';
                foreach ($result['sections'] as &$section) {
                    unset($section['feedback'], $section['hint'], $section['simpler'], $section['extraexample']);
                    $section['extra'] = 'ignored';
                }
                unset($section);
            }
            return ['candidates' => [['finishReason' => 'STOP', 'content' =>
                ['parts' => [['text' => json_encode($result)]]]]]];
        }
    };
    $activity = (object)['id' => 1, 'gradeband' => 'G9', 'pagerange' => '', 'name' => 'Cities',
        'proficiency' => 'B1', 'topic' => 'Urban areas', 'duration' => 60, 'instructions' => ''];
    $partial = ['sections' => []];
    foreach ([2, 3, 2, 3] as $stage => $expected) {
        $part = $mock->generate_stage($activity, [], $stage, $partial);
        if (count($part['sections']) !== $expected || count($mock->requests) !== $stage + 1 ||
                count($mock->requests[$stage]['contents'][0]['parts']) !== 2) {
            throw new \RuntimeException('Wrong section group or source request at stage ' . $stage);
        }
        $partial['sections'] = array_merge($partial['sections'], $part['sections']);
    }
    if (array_column($partial['sections'], 'kind') !== \mod_aienglishlesson\local\lesson::KINDS) {
        throw new \RuntimeException('Section order changed');
    }
    $part = $mock->generate_stage($activity, [], 4, $partial);
    if (count($part['quiz']) !== 10 || count($mock->requests[4]['contents'][0]['parts']) !== 1) {
        throw new \RuntimeException('Quiz stage changed');
    }
    $partial['quiz'] = $part['quiz'];
    $assembled = \mod_aienglishlesson\local\gemini::assemble($activity, $partial);
    if (count($assembled['sections']) !== 10 || count($assembled['quiz']) !== 10) {
        throw new \RuntimeException('Final lesson invalid');
    }
    $jobs = \mod_aienglishlesson\local\jobs::class;
    if ($jobs::generation_model('gemini', 'gemini-3.5-flash-lite', 2, []) !== 'gemini-3.5-flash-lite' ||
            $jobs::generation_model('gemini', 'gemini-3.5-flash-lite', 3, []) !== 'gemini-3.8-flash' ||
            $jobs::generation_model('gemini', 'gemini-3.5-flash-lite', 1, ['generationmodel' => 'gemini-3.8-flash']) !== 'gemini-3.8-flash' ||
            $jobs::generation_model('openrouter', 'gemini-3.5-flash-lite', 3, []) !== 'gemini-3.5-flash-lite') {
        throw new \RuntimeException('Wrong fallback selection');
    }
    $mock->use_generation_model('gemini-3.8-flash')->generate_stage($activity, [], 0, ['sections' => []]);
    $fallbackrequest = end($mock->requests);
    if (end($mock->paths) !== 'models/gemini-3.8-flash:generateContent' ||
            ($fallbackrequest['generationConfig']['thinkingConfig']['thinkingLevel'] ?? '') !== 'low' ||
            ($fallbackrequest['generationConfig']['maxOutputTokens'] ?? 0) !== 65536) {
        throw new \RuntimeException('Fallback request used wrong model settings');
    }
    $mock->use_generation_model('gemini-3.5-flash-lite');
    $mock->formatting = true;
    $formatted = $mock->generate_stage($activity, [], 0, ['sections' => []]);
    if (count($formatted['sections']) !== 2 || isset($formatted['sections'][0]['extra']) ||
            ($formatted['sections'][0]['hint'] ?? null) !== '') {
        throw new \RuntimeException('Optional formatting differences were rejected');
    }
    $mock->formatting = false;
    $mock->invalidjson = true;
    $before = count($mock->requests);
    $repaired = $mock->generate_stage($activity, [], 0, ['sections' => []]);
    if (count($repaired['sections']) !== 2 || count($mock->requests) !== $before + 2) {
        throw new \RuntimeException('Malformed JSON was not repaired once');
    }
    $mock->invalidjson = false;
    $mock->malformed = true;
    try {
        $mock->diagnose(3, $activity, []);
        throw new \RuntimeException('Malformed section list accepted');
    } catch (\mod_aienglishlesson\local\provider_error $e) {
        $details = $mock->diagnostic_details();
        if ($e->getMessage() !== 'response' || ($details['validation_failure'] ?? '') !== 'section_count_or_type' ||
                ($details['expected_sections'] ?? null) !== 2 || ($details['received_sections'] ?? null) !== 0) {
            throw new \RuntimeException('Malformed section diagnostic missing');
        }
    }
    echo "Split generation checks passed\n";
}
