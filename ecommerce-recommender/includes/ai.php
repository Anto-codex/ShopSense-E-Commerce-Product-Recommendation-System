<?php
/**
 * AI client for natural-language product search.
 * Talks to any OpenAI-compatible endpoint (POST {base}/chat/completions):
 *   - Ollama (local):   http://127.0.0.1:11434/v1   no key
 *   - OpenAI / Groq / OpenRouter / Together ...:   needs AI_BASE_URL, AI_MODEL, AI_API_KEY
 * The model only turns the sentence into JSON filters. The products always come
 * from the database, so the AI can never invent a product.
 */

function ai_config(): array
{
    $c = (array) config('ai', []);
    $provider = strtolower((string) ($c['provider'] ?? 'none'));
    $defaults = [
        'ollama' => ['base_url' => 'http://127.0.0.1:11434/v1', 'model' => 'llama3.2:3b'],
        'openai' => ['base_url' => 'https://api.openai.com/v1', 'model' => 'gpt-4o-mini'],
    ];
    $d = $defaults[$provider] ?? ['base_url' => '', 'model' => ''];
    $base = (string) ($c['base_url'] ?? '');
    $model = (string) ($c['model'] ?? '');
    return [
        'provider' => $provider,
        'base_url' => rtrim($base !== '' ? $base : $d['base_url'], '/'),
        'model'    => $model !== '' ? $model : $d['model'],
        'api_key'  => (string) ($c['api_key'] ?? ''),
        'timeout'  => max(5, (int) ($c['timeout'] ?? 45)),
    ];
}

function ai_enabled(): bool
{
    $c = ai_config();
    if (!in_array($c['provider'], ['ollama', 'openai'], true) || $c['base_url'] === '' || $c['model'] === '') {
        return false;
    }
    return $c['provider'] === 'ollama' || $c['api_key'] !== '';
}

/** Why AI is off, in plain words (shown on the status page). */
function ai_disabled_reason(): string
{
    $c = ai_config();
    if ($c['provider'] === 'none') {
        return 'AI_PROVIDER is "none".';
    }
    if (!in_array($c['provider'], ['ollama', 'openai'], true)) {
        return 'AI_PROVIDER must be ollama, openai or none.';
    }
    if ($c['provider'] === 'openai' && $c['api_key'] === '') {
        return 'AI_API_KEY is empty.';
    }
    return '';
}

/** One HTTP request. Returns ['ok', 'code', 'body', 'error']. */
function ai_http(string $method, string $url, ?array $payload, string $apiKey, int $timeout): array
{
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    if ($apiKey !== '') {
        $headers[] = 'Authorization: Bearer ' . $apiKey;
    }
    $body = $payload === null ? null : json_encode($payload);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $resp = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($resp === false) {
            return ['ok' => false, 'code' => 0, 'body' => '', 'error' => $err !== '' ? $err : 'Request failed'];
        }
    } else {
        $ctx = stream_context_create(['http' => [
            'method'        => $method,
            'header'        => implode("\r\n", $headers),
            'content'       => $body === null ? '' : $body,
            'timeout'       => $timeout,
            'ignore_errors' => true,
        ]]);
        $resp = @file_get_contents($url, false, $ctx);
        if ($resp === false) {
            return ['ok' => false, 'code' => 0, 'body' => '', 'error' => 'Could not connect'];
        }
        $code = 0;
        if (!empty($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0], $m)) {
            $code = (int) $m[1];
        }
    }
    $ok = $code >= 200 && $code < 300;
    return ['ok' => $ok, 'code' => $code, 'body' => (string) $resp, 'error' => $ok ? '' : 'HTTP ' . $code];
}

/** Check that the AI server answers and the model exists. Used by status.php. */
function ai_ping(): array
{
    if (!ai_enabled()) {
        return ['ok' => false, 'message' => 'AI is off. ' . ai_disabled_reason()];
    }
    $c = ai_config();
    $r = ai_http('GET', $c['base_url'] . '/models', null, $c['api_key'], 8);
    if (!$r['ok']) {
        return ['ok' => false, 'message' => ai_error_text($c, $r)];
    }
    $data = json_decode($r['body'], true);
    $ids = [];
    foreach (($data['data'] ?? []) as $m) {
        if (isset($m['id'])) {
            $ids[] = (string) $m['id'];
        }
    }
    if ($c['provider'] === 'ollama' && $ids) {
        $found = false;
        foreach ($ids as $id) {
            if ($id === $c['model'] || strpos($id, $c['model']) === 0) {
                $found = true;
            }
        }
        if (!$found) {
            return ['ok' => false, 'message' => 'Ollama is running but model "' . $c['model'] . '" is not installed. Run: ollama pull ' . $c['model']];
        }
    }
    return ['ok' => true, 'message' => 'Connected. Model: ' . $c['model']];
}

function ai_error_text(array $c, array $r): string
{
    if ($r['code'] === 0) {
        return $c['provider'] === 'ollama'
            ? 'Could not reach Ollama at ' . $c['base_url'] . '. Is it running? (' . $r['error'] . ')'
            : 'Could not reach the AI service. (' . $r['error'] . ')';
    }
    if ($r['code'] === 401 || $r['code'] === 403) {
        return 'The API key was rejected (HTTP ' . $r['code'] . '). Check AI_API_KEY.';
    }
    if ($r['code'] === 404 && $c['provider'] === 'ollama') {
        return 'Model "' . $c['model'] . '" was not found. Run: ollama pull ' . $c['model'];
    }
    if ($r['code'] === 429) {
        return 'The AI service is rate limiting requests (HTTP 429). Try again shortly.';
    }
    return 'The AI service returned an error (' . $r['error'] . ').';
}

/** Pull the first JSON object out of a model reply (models sometimes add text or code fences). */
function ai_extract_json(string $text): ?array
{
    $start = strpos($text, '{');
    $end = strrpos($text, '}');
    if ($start === false || $end === false || $end <= $start) {
        return null;
    }
    $data = json_decode(substr($text, $start, $end - $start + 1), true);
    return is_array($data) ? $data : null;
}

/**
 * Ask the model to convert a shopper sentence into search filters.
 * Returns ['filters' => array|null, 'error' => string|null, 'raw' => string].
 */
function ai_parse_query(string $query, array $categories): array
{
    $c = ai_config();
    $slugs = [];
    $lines = [];
    foreach ($categories as $cat) {
        $slugs[] = $cat['slug'];
        $lines[] = $cat['slug'] . ' = ' . $cat['name'];
    }
    $system = "You turn a shopper's request into search filters for an online store.\n"
        . "Reply with ONLY one JSON object. No explanation, no markdown.\n"
        . "Keys:\n"
        . "- keywords: array of up to 5 short lowercase product words (singular, no filler words, no prices)\n"
        . "- category: one of the slugs below, or null if unsure\n"
        . "- min_price: number or null\n"
        . "- max_price: number or null\n"
        . "- sort: one of relevance, price_asc, price_desc, rating\n"
        . "Prices are plain numbers in the store currency (" . config('currency', '₹') . "). Use null when the shopper gives no price.\n"
        . "Categories:\n" . implode("\n", $lines) . "\n"
        . "Example request: running shoes under 3000\n"
        . 'Example reply: {"keywords":["running","shoe"],"category":"footwear","min_price":null,"max_price":3000,"sort":"relevance"}';

    $payload = [
        'model'       => $c['model'],
        'temperature' => 0,
        'stream'      => false,
        'messages'    => [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $query],
        ],
    ];
    $r = ai_http('POST', $c['base_url'] . '/chat/completions', $payload, $c['api_key'], $c['timeout']);
    if (!$r['ok']) {
        return ['filters' => null, 'error' => ai_error_text($c, $r), 'raw' => ''];
    }
    $data = json_decode($r['body'], true);
    $text = (string) ($data['choices'][0]['message']['content'] ?? '');
    $json = ai_extract_json($text);
    if ($json === null) {
        return ['filters' => null, 'error' => 'The AI reply was not valid JSON.', 'raw' => $text];
    }
    return ['filters' => normalize_filters($json, $slugs), 'error' => null, 'raw' => $text];
}
