<?php
namespace mod_aienglishlesson\local;
defined('MOODLE_INTERNAL') || die();

/** Free OpenRouter route for lesson generation. Never selects a paid model or paid PDF parser. */
class openrouter extends gemini {
    protected function config(): \stdClass {
        $c = get_config('aienglishlesson');
        if (($c->provider ?? '') !== 'openrouter' || empty($c->eligible) || empty($c->freeonly) ||
                empty($c->openrouterapikey)) {
            throw new provider_error('configuration');
        }
        $c->apikey = $c->openrouterapikey;
        $c->model = 'openrouter/free';
        return $c;
    }

    /** Convert the plugin's bounded source parts into OpenRouter chat content. */
    public static function chat_content(array $parts): array {
        $content = [];
        $haspdf = false;
        foreach ($parts as $part) {
            if (isset($part['text']) && is_string($part['text'])) {
                $content[] = ['type' => 'text', 'text' => $part['text']];
                continue;
            }
            if (isset($part['_media'])) { throw new provider_error('medialimit'); }
            $inline = $part['inlineData'] ?? null;
            $mime = is_array($inline) ? ($inline['mimeType'] ?? '') : '';
            $data = is_array($inline) ? ($inline['data'] ?? '') : '';
            if (!is_string($data) || $data === '' || !is_string($mime)) { throw new provider_error('media'); }
            if ($mime === 'application/pdf') {
                $haspdf = true;
                $content[] = ['type' => 'file', 'file' => ['filename' => 'source.pdf',
                    'file_data' => 'data:application/pdf;base64,' . $data]];
            } else if (in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
                $content[] = ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $mime . ';base64,' . $data]];
            } else {
                throw new provider_error('media');
            }
        }
        return [$content, $haspdf];
    }

    public function test(): void {
        $this->purpose = 'test';
        $this->config();
        $result = $this->request('POST', 'chat/completions', ['contents' => [[
            'role' => 'user', 'parts' => [['text' => 'Reply with one English greeting.']]]],
            'generationConfig' => ['maxOutputTokens' => 64]]);
        if (trim((string)($result['candidates'][0]['content']['parts'][0]['text'] ?? '')) === '') {
            throw new provider_error('response');
        }
    }

    protected function request(string $method, string $path, ?array $body = null, int $maxbytes = 1000000,
            int $maxattempts = 3, int $timeout = 0): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $c = $this->config();
        if ($method !== 'POST' || !is_array($body['contents'][0]['parts'] ?? null)) {
            throw new provider_error('invalidrequest');
        }
        [$content, $haspdf] = self::chat_content($body['contents'][0]['parts']);
        $payload = ['model' => 'openrouter/free', 'messages' => [['role' => 'user', 'content' => $content]],
            'max_tokens' => min(8192, max(64, (int)($body['generationConfig']['maxOutputTokens'] ?? 1024)))];
        if (($body['generationConfig']['responseMimeType'] ?? '') === 'application/json') {
            $payload['response_format'] = ['type' => 'json_object'];
        }
        if ($haspdf) {
            $payload['plugins'] = [['id' => 'file-parser', 'pdf' => ['engine' => 'cloudflare-ai']]];
        }
        $options = ['CURLOPT_TIMEOUT' => $timeout ?: min(300, max(10, (int)($c->timeout ?? 120))),
            'CURLOPT_CONNECTTIMEOUT' => 15, 'CURLOPT_FOLLOWLOCATION' => false];
        for ($attempt = 1; $attempt <= $maxattempts; $attempt++) {
            $usageid = $this->reserve($c->model);
            $curl = new \curl();
            $curl->setHeader(['Content-Type: application/json', 'Authorization: Bearer ' . $c->apikey]);
            $raw = $curl->post('https://openrouter.ai/api/v1/chat/completions', json_encode($payload), $options);
            $status = (int)($curl->get_info()['http_code'] ?? 0);
            $errno = (int)$curl->get_errno();
            $this->record_usage($usageid, $status, $raw);
            if ($this->capturediagnostic) {
                $this->diagnostic = self::error_details(is_string($raw) ? $raw : '', $status, $c->apikey);
                $this->diagnostic['curl_errno'] = $errno;
                $this->diagnostic['model'] = $c->model;
                $this->diagnostic['max_output_tokens'] = $payload['max_tokens'];
                $this->diagnostic['pdf_parser'] = $haspdf ? 'cloudflare-ai' : 'none';
            }
            if ($attempt < $maxattempts && ($status === 0 || $status === 408 || $status === 429 || $status >= 500 || $errno)) {
                usleep((2 ** ($attempt - 1) * 1000000) + random_int(0, 500000));
                continue;
            }
            self::check_response($errno, $status);
            break;
        }
        if (!is_string($raw) || strlen($raw) > $maxbytes) { throw new provider_error('response'); }
        $reply = json_decode($raw, true);
        if (!is_array($reply)) { throw new provider_error('response'); }
        $choice = $reply['choices'][0] ?? [];
        $text = $choice['message']['content'] ?? null;
        if (!is_string($text)) { throw new provider_error('response'); }
        $reason = $choice['finish_reason'] ?? '';
        return ['candidates' => [['finishReason' => $reason === 'stop' ? 'STOP' :
            ($reason === 'length' ? 'MAX_TOKENS' : strtoupper((string)$reason)),
            'content' => ['parts' => [['text' => $text]]]]],
            'usageMetadata' => ['promptTokenCount' => (int)($reply['usage']['prompt_tokens'] ?? 0),
                'candidatesTokenCount' => (int)($reply['usage']['completion_tokens'] ?? 0)]];
    }
}
