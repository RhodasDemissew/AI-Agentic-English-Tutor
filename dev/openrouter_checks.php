<?php
namespace {
    define('MOODLE_INTERNAL', true);
    define('DAYSECS', 86400);
    $CFG = (object)['libdir' => __DIR__];
    function get_config($component, $name = null) {
        return (object)['provider' => 'openrouter', 'eligible' => 1, 'freeonly' => 1,
            'openrouterapikey' => 'FICTIONAL-SECRET', 'timeout' => 30];
    }
    class curl {
        public static array $headers = [];
        public static array $body = [];
        public static string $url = '';
        public function setHeader(array $headers): void { self::$headers = $headers; }
        public function post(string $url, string $body, array $options): string {
            self::$url = $url;
            self::$body = json_decode($body, true);
            return json_encode(['choices' => [['finish_reason' => 'stop',
                'message' => ['content' => '{"readable":true,"sections":[]}']]],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 12]]);
        }
        public function get_info(): array { return ['http_code' => 200]; }
        public function get_errno(): int { return 0; }
    }
}
namespace {
    require_once __DIR__ . '/../aienglishlesson/classes/local/provider.php';
    require_once __DIR__ . '/../aienglishlesson/classes/local/provider_error.php';
    require_once __DIR__ . '/../aienglishlesson/classes/local/gemini.php';
    require_once __DIR__ . '/../aienglishlesson/classes/local/openrouter.php';
    $provider = new class extends \mod_aienglishlesson\local\openrouter {
        protected function reserve(string $model): int { return 1; }
        protected function record_usage(int $usageid, int $status, ?string $raw): void {}
        public function send(array $parts): array {
            return $this->request('POST', 'unused', ['contents' => [['parts' => $parts]],
                'generationConfig' => ['responseMimeType' => 'application/json', 'maxOutputTokens' => 8192]]);
        }
    };
    $parts = [['text' => 'Source file: chapter.pdf'],
        ['inlineData' => ['mimeType' => 'application/pdf', 'data' => 'JVBERi0x']],
        ['text' => 'Return JSON only.']];
    $result = $provider->send($parts);
    $body = \curl::$body;
    if ($body['model'] !== 'openrouter/free' || $body['max_tokens'] !== 8192 ||
            $body['plugins'][0]['pdf']['engine'] !== 'cloudflare-ai' ||
            $body['messages'][0]['content'][1]['type'] !== 'file' ||
            $body['response_format']['type'] !== 'json_object' ||
            \curl::$url !== 'https://openrouter.ai/api/v1/chat/completions' ||
            $result['candidates'][0]['finishReason'] !== 'STOP') {
        throw new \RuntimeException('OpenRouter request or response mapping failed');
    }
    $provider->test();
    try {
        $provider->send([['_media' => ['mimeType' => 'application/pdf', 'data' => '%PDF-large']]]);
        throw new \RuntimeException('Large inline media was silently accepted');
    } catch (\mod_aienglishlesson\local\provider_error $e) {
        if ($e->getMessage() !== 'medialimit') { throw $e; }
    }
    if (isset(\curl::$body['plugins']) || \curl::$body['model'] !== 'openrouter/free') {
        throw new \RuntimeException('Text-only test used a PDF parser or paid model');
    }
    echo "OpenRouter checks passed\n";
}
