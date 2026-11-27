<?php
define('MOODLE_INTERNAL', true);
define('DAYSECS', 86400);
require_once __DIR__ . '/../aienglishlesson/classes/local/provider.php';
require_once __DIR__ . '/../aienglishlesson/classes/local/gemini.php';
use mod_aienglishlesson\local\gemini;
$key = 'test-secret-key';
$raw = json_encode(['error' => ['status' => 'UNAVAILABLE',
    'message' => 'Overloaded ' . $key . ' https://example.test/?key=secret',
    'details' => ['private' => 'SOURCE_CONTENT']], 'request' => 'SOURCE_CONTENT']);
$result = gemini::error_details($raw, 503, $key);
if ($result['provider_status'] !== 'UNAVAILABLE' || $result['http_status'] !== 503 ||
        str_contains(json_encode($result), $key) || str_contains(json_encode($result), 'SOURCE_CONTENT') ||
        str_contains(json_encode($result), 'example.test')) {
    throw new RuntimeException('Error metadata or redaction failed');
}
$html = gemini::error_details('<html>Private proxy content</html>', 503, $key);
if (isset($html['provider_message']) || !isset($html['response_format'])) {
    throw new RuntimeException('Non-JSON body leaked');
}
$large = gemini::error_details(str_repeat('x', 1000001), 503, $key);
if (!isset($large['response_format'])) { throw new RuntimeException('Oversized response accepted'); }
echo "Provider error checks passed\n";
