<?php
/**
 * Gemini_Service: a small wrapper around the Google Gemini API.
 *
 * Uses plain curl (no Composer dependencies) and is loaded only by the
 * endpoints that need it, so a missing API key fails only those calls.
 *
 * Configuration (in config.php):
 *   GEMINI_API_KEY   required, read from .env
 *   GEMINI_MODEL     optional, default gemini-2.5-flash
 *   GEMINI_TIMEOUT   optional, seconds
 *
 * Every public method returns:
 *   [
 *     'ok'    => bool,
 *     'text'  => string|null,    extracted candidate text on success
 *     'raw'   => mixed|null,     parsed API response or error payload
 *     'error' => string|null,    human-readable error on failure
 *   ]
 */

class Gemini_Service {

    const DEFAULT_MODEL    = 'gemini-2.5-flash';
    const DEFAULT_TIMEOUT  = 30;
    const BASE_URL         = 'https://generativelanguage.googleapis.com/v1beta/models/';
    const INLINE_FILE_LIMIT_BYTES = 18 * 1024 * 1024;  // ~18MB inline ceiling

    private string $api_key;
    private string $model;
    private int    $timeout;

    public function __construct(?string $api_key = null, ?string $model = null) {
        $configured_key = $api_key ?? (defined('GEMINI_API_KEY') ? GEMINI_API_KEY : null);
        if (empty($configured_key) || $configured_key === 'YOUR_GEMINI_API_KEY_HERE') {
            throw new RuntimeException(
                'Gemini_Service: GEMINI_API_KEY is not configured in config.php'
            );
        }
        $this->api_key = $configured_key;
        $this->model   = $model ?? (defined('GEMINI_MODEL') ? GEMINI_MODEL : self::DEFAULT_MODEL);
        $this->timeout = defined('GEMINI_TIMEOUT') ? (int) GEMINI_TIMEOUT : self::DEFAULT_TIMEOUT;
    }

    /* =====================================================================
     * Public methods
     * ===================================================================== */

    /**
     * Plain text completion.
     */
    public function generateText(string $prompt, array $options = []): array {
        if (trim($prompt) === '') {
            return $this->fail('Prompt is empty');
        }
        $payload = [
            'contents' => [
                ['parts' => [['text' => $prompt]]],
            ],
        ];
        if (!empty($options['generationConfig'])) {
            $payload['generationConfig'] = $options['generationConfig'];
        }
        return $this->call($payload);
    }

    /**
     * Create one image from a text prompt. Tries current Gemini image models.
     *
     * @return array{ok:bool, mime:string|null, bytes:string|null, model_used:string|null, error:string|null}
     */
    public function generateImage(string $prompt): array
    {
        if (trim($prompt) === '') {
            return ['ok' => false, 'mime' => null, 'bytes' => null, 'model_used' => null, 'error' => 'Image prompt is empty'];
        }

        $models = [
            'gemini-2.5-flash-image',
            'gemini-3.1-flash-image',
            'gemini-3-pro-image-preview',
        ];
        $last = 'No image model attempted';

        foreach ($models as $model) {
            $url = self::BASE_URL . rawurlencode($model) . ':generateContent?key=' . rawurlencode($this->api_key);
            $payload = [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => [
                    'responseModalities' => ['IMAGE'],
                ],
            ];
            $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($body === false) {
                return ['ok' => false, 'mime' => null, 'bytes' => null, 'model_used' => null, 'error' => 'Image payload encoding failed'];
            }

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
                CURLOPT_TIMEOUT        => 90,
                CURLOPT_CONNECTTIMEOUT => 10,
            ]);
            $resp_body = curl_exec($ch);
            $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curl_err  = curl_error($ch);
            curl_close($ch);

            if ($resp_body === false) {
                $last = 'curl: ' . ($curl_err ?: 'unknown');
                continue;
            }

            $decoded = json_decode((string) $resp_body, true);
            if (!is_array($decoded)) {
                $last = 'Non-JSON image response (HTTP ' . $http_code . ')';
                continue;
            }
            if ($http_code !== 200) {
                $last = (string) ($decoded['error']['message'] ?? ('HTTP ' . $http_code));
                if (stripos($last, 'not found') !== false || stripos($last, 'not supported') !== false) {
                    continue;
                }
                if (stripos($last, 'quota') !== false) {
                    continue;
                }
                continue;
            }

            $parts = $decoded['candidates'][0]['content']['parts'] ?? [];
            foreach ($parts as $part) {
                $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
                if (!is_array($inline) || empty($inline['data'])) {
                    continue;
                }
                $bytes = base64_decode((string) $inline['data'], true);
                if ($bytes === false || $bytes === '') {
                    continue;
                }
                $mime = (string) ($inline['mimeType'] ?? $inline['mime_type'] ?? 'image/png');
                return [
                    'ok'         => true,
                    'mime'       => $mime,
                    'bytes'      => $bytes,
                    'model_used' => $model,
                    'error'      => null,
                ];
            }

            $last = 'Model ' . $model . ' returned no image';
        }

        return ['ok' => false, 'mime' => null, 'bytes' => null, 'model_used' => null, 'error' => $last];
    }

    /**
     * Multimodal: text prompt plus a single file inlined into the request.
     * Use for images and small PDFs. For files larger than ~18 MB use the
     * Files API upload flow (not implemented here yet).
     */
    public function generateWithFile(string $prompt, string $file_path, array $options = []): array {
        if (trim($prompt) === '') {
            return $this->fail('Prompt is empty');
        }
        if (!is_file($file_path) || !is_readable($file_path)) {
            return $this->fail('File not found or unreadable: ' . $file_path);
        }
        $size = (int) filesize($file_path);
        if ($size > self::INLINE_FILE_LIMIT_BYTES) {
            return $this->fail(sprintf(
                'File too large for inline upload (%d bytes > %d byte limit)',
                $size, self::INLINE_FILE_LIMIT_BYTES
            ));
        }

        $mime = @mime_content_type($file_path) ?: 'application/octet-stream';
        $b64  = base64_encode((string) file_get_contents($file_path));

        $payload = [
            'contents' => [
                ['parts' => [
                    ['text' => $prompt],
                    ['inline_data' => ['mime_type' => $mime, 'data' => $b64]],
                ]],
            ],
        ];
        if (!empty($options['generationConfig'])) {
            $payload['generationConfig'] = $options['generationConfig'];
        }
        return $this->call($payload);
    }

    /* =====================================================================
     * Internals
     * ===================================================================== */

    private function call(array $payload): array {
        $url = self::BASE_URL
             . rawurlencode($this->model)
             . ':generateContent?key=' . rawurlencode($this->api_key);

        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            return $this->fail('Payload JSON encoding failed: ' . json_last_error_msg());
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);

        $resp_body = curl_exec($ch);
        $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_err  = curl_error($ch);
        curl_close($ch);

        if ($resp_body === false) {
            return $this->fail('curl error: ' . ($curl_err !== '' ? $curl_err : 'unknown'));
        }

        $decoded = json_decode((string) $resp_body, true);

        if (!is_array($decoded)) {
            return $this->fail(
                'Non-JSON response from Gemini API (HTTP ' . $http_code . ')',
                ['raw' => substr((string) $resp_body, 0, 500)]
            );
        }

        if ($http_code !== 200) {
            $api_msg = $decoded['error']['message'] ?? ('HTTP ' . $http_code);
            return $this->fail('Gemini API error: ' . $api_msg, ['raw' => $decoded]);
        }

        // Pull the first candidate's first part text. If structure
        // differs, fall through to raw and let the caller dig.
        $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;

        return [
            'ok'    => true,
            'text'  => $text,
            'raw'   => $decoded,
            'error' => null,
        ];
    }

    private function fail(string $msg, array $extra = []): array {
        return [
            'ok'    => false,
            'text'  => null,
            'raw'   => $extra['raw'] ?? null,
            'error' => $msg,
        ];
    }

    /* =====================================================================
     * generateWithSearch: a resilient call with a model fallback chain,
     * exponential back-off, and optional Google Search grounding.
     *
     * Returns:
     *   ['ok'=>bool, 'text'=>string|null, 'model_used'=>string|null,
     *    'attempts'=>int, 'error'=>string|null]
     * ===================================================================== */

    public function generateWithSearch(string $prompt, array $opts = []): array {
        if (trim($prompt) === '') {
            return ['ok' => false, 'text' => null, 'model_used' => null, 'attempts' => 0, 'error' => 'Prompt is empty'];
        }

        // Model fallback chain — from GEMINI_MODEL_CHAIN constant or a built-in default
        $chain_str   = defined('GEMINI_MODEL_CHAIN') ? (string) GEMINI_MODEL_CHAIN : '';
        $model_chain = array_values(array_filter(array_map('trim', explode(',', $chain_str))));
        if (empty($model_chain)) {
            $model_chain = [
                'gemini-2.5-flash',
                'gemini-3.5-flash',
                'gemini-3.5-flash-lite',
            ];
        }

        $temperature           = (float) ($opts['temperature']             ?? 0.2);
        $max_retries_per_model = (int)   ($opts['max_retries_per_model']   ?? 5);
        $initial_backoff       = (float) ($opts['initial_backoff_seconds'] ?? 10.0);
        $max_backoff           = (float) ($opts['max_backoff_seconds']      ?? 120.0);
        $use_grounding         = (bool)  ($opts['use_grounding']           ?? true);
        $timeout               = (int)   ($opts['timeout_seconds']         ?? 90);
        $max_output_tokens     = isset($opts['max_output_tokens']) ? (int) $opts['max_output_tokens'] : null;

        $total_attempts = 0;
        $last_error     = 'No models attempted';

        foreach ($model_chain as $model_name) {
            $backoff = $initial_backoff;

            for ($attempt = 1; $attempt <= $max_retries_per_model; $attempt++) {
                $total_attempts++;

                $res = $this->callWithSearch($prompt, $model_name, $temperature, $use_grounding, $timeout, $max_output_tokens);

                if ($res['ok']) {
                    if (empty($res['text'])) {
                        // Empty response — treat as retryable
                        $last_error = 'Empty response from ' . $model_name;
                    } else {
                        return [
                            'ok'         => true,
                            'text'       => $res['text'],
                            'model_used' => $model_name,
                            'attempts'   => $total_attempts,
                            'error'      => null,
                        ];
                    }
                } else {
                    $err       = (string) ($res['error'] ?? '');
                    $http_code = (int)    ($res['http_code'] ?? 0);
                    $last_error = $err;

                    if (!$this->isRetryableError($err, $http_code)) {
                        // Non-retryable (e.g. 400 Bad Request, auth error) — skip this model entirely
                        break;
                    }
                }

                if ($attempt < $max_retries_per_model) {
                    // Jitter: wait = min(backoff + random(0, backoff * 0.3), max_backoff)
                    $jitter = (float) mt_rand(0, (int) ($backoff * 300)) / 1000.0;
                    $wait   = min($backoff + $jitter, $max_backoff);
                    sleep((int) ceil($wait));
                    $backoff = min($backoff * 2.0, $max_backoff);
                }
            }
            // All retries for this model exhausted — fall through to next model
        }

        return [
            'ok'         => false,
            'text'       => null,
            'model_used' => null,
            'attempts'   => $total_attempts,
            'error'      => 'All models failed after retries. Last: ' . $last_error,
        ];
    }

    private function callWithSearch(string $prompt, string $model, float $temperature, bool $use_grounding, int $timeout, ?int $max_output_tokens = null): array {
        $url = self::BASE_URL . rawurlencode($model) . ':generateContent?key=' . rawurlencode($this->api_key);

        $generationConfig = ['temperature' => $temperature];
        if ($max_output_tokens !== null && $max_output_tokens > 0) {
            $generationConfig['maxOutputTokens'] = $max_output_tokens;
        }

        $payload = [
            'contents'         => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => $generationConfig,
        ];
        if ($use_grounding) {
            // Gemini REST v1beta Google Search grounding
            $payload['tools'] = [['google_search' => new \stdClass()]];
        }

        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            return ['ok' => false, 'text' => null, 'http_code' => 0, 'error' => 'Payload encoding failed', 'raw' => null];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);

        $resp_body = curl_exec($ch);
        $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_err  = curl_error($ch);
        curl_close($ch);

        if ($resp_body === false) {
            return ['ok' => false, 'text' => null, 'http_code' => 0, 'error' => 'curl: ' . ($curl_err ?: 'unknown'), 'raw' => null];
        }

        $decoded = json_decode((string) $resp_body, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'text' => null, 'http_code' => $http_code, 'error' => 'Non-JSON response (HTTP ' . $http_code . ')', 'raw' => null];
        }

        if ($http_code !== 200) {
            $api_msg = $decoded['error']['message'] ?? ('HTTP ' . $http_code);
            return ['ok' => false, 'text' => null, 'http_code' => $http_code, 'error' => $api_msg, 'raw' => $decoded];
        }

        // Extract text — join all parts[*].text from first candidate
        $text      = null;
        $candidates = $decoded['candidates'] ?? [];
        if (!empty($candidates)) {
            $parts      = $candidates[0]['content']['parts'] ?? [];
            $text_parts = [];
            foreach ($parts as $p) {
                if (isset($p['text']) && (string) $p['text'] !== '') {
                    $text_parts[] = $p['text'];
                }
            }
            if ($text_parts) {
                $text = implode("\n", $text_parts);
            }
        }

        return ['ok' => true, 'text' => $text, 'http_code' => $http_code, 'error' => null, 'raw' => $decoded];
    }

    private function isRetryableError(string $err, int $http_code): bool {
        // Daily quota does not clear during a short backoff. Move to the next model.
        if (stripos($err, 'exceeded your current quota') !== false || stripos($err, 'quota') !== false) {
            return false;
        }
        if ($http_code === 503 || $http_code === 429) return true;
        $keywords = ['UNAVAILABLE', 'RESOURCE_EXHAUSTED', 'high demand', 'overloaded', 'rate limit'];
        foreach ($keywords as $kw) {
            if (stripos($err, $kw) !== false) return true;
        }
        return false;
    }
}
