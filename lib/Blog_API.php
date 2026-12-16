<?php
/**
 * Blog list, manual save, and Gemini draft plus picture.
 */

function api_success(array $data, string $message = 'OK', int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status'  => 'success',
        'message' => $message,
        'data'    => $data,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_error(string $message, int $code = 400, array $data = []): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status'  => 'error',
        'message' => $message,
        'data'    => $data,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function blog_preview_url(string $imageUrl): string
{
    $imageUrl = trim($imageUrl);
    if ($imageUrl === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $imageUrl)) {
        return $imageUrl;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $origin = ($https ? 'https' : 'http') . '://' . $host;
    if (str_starts_with($imageUrl, '/')) {
        return $origin . $imageUrl;
    }
    return $imageUrl;
}

function blog_shape(array $row): array
{
    $row['imagePreview'] = blog_preview_url((string) ($row['imageUrl'] ?? ''));
    return $row;
}

function blog_meta(): void
{
    $key = defined('GEMINI_API_KEY') ? (string) GEMINI_API_KEY : '';
    api_success([
        'gemini_configured' => $key !== '' && $key !== 'YOUR_GEMINI_API_KEY_HERE',
        'model'             => defined('GEMINI_MODEL') ? GEMINI_MODEL : 'gemini-2.5-flash',
        'images_from'       => 'gemini',
    ], 'OK');
}

function blog_list($db): void
{
    $db->query(
        'SELECT id, title, heading, body, imageUrl, source, createdDate
           FROM blogs
          ORDER BY createdDate DESC, id DESC'
    );
    if (!$db->execute()) {
        api_error('Failed to load blogs', 500);
    }
    $rows = $db->stmt_fetch_all() ?: [];
    $items = array_map('blog_shape', $rows);
    api_success(['blogs' => $items], 'OK');
}

function blog_next_id($db): int
{
    $db->query('SELECT COALESCE(MAX(id), 0) + 1 AS next_id FROM blogs');
    if (!$db->execute()) {
        api_error('Failed to allocate a blog id', 500);
    }
    $row = $db->stmt_fetch();
    $next = (int) ($row['next_id'] ?? 1);
    return $next > 0 ? $next : 1;
}

function blog_insert($db, array $row): int
{
    $lastError = '';
    for ($try = 0; $try < 3; $try++) {
        $id = blog_next_id($db);
        $row['id'] = $id;
        if ($db->insert('blogs', $row)) {
            return $id;
        }
        $lastError = (string) $db->lastError;
        if (stripos($lastError, 'Duplicate') === false) {
            break;
        }
    }
    api_error('Failed to save blog' . ($lastError !== '' ? ': ' . $lastError : ''), 500);
}

function blog_add($db, array $data): void
{
    set_time_limit(180);
    $title = trim((string) ($data['title'] ?? ''));
    $body  = trim((string) ($data['body'] ?? ''));
    if ($title === '') {
        api_error('Topic is required', 400);
    }
    if ($body === '') {
        api_error('Content is required', 400);
    }
    if (mb_strlen($title) > 255) {
        api_error('Topic is too long (max 255 characters)', 400);
    }

    $heading = trim((string) ($data['heading'] ?? $title));
    if ($heading === '') {
        $heading = $title;
    }
    if (mb_strlen($heading) > 255) {
        api_error('Heading is too long (max 255 characters)', 400);
    }

    $imageUrl = trim((string) ($data['imageUrl'] ?? ''));
    $imageError = '';
    $imageModel = '';
    if ($imageUrl === '') {
        $made = blog_make_image($title, $heading, mb_substr($body, 0, 500), '');
        $imageUrl = $made['url'];
        $imageError = $made['error'];
        $imageModel = $made['model'];
    }

    $row = [
        'title'       => $title,
        'heading'     => $heading,
        'body'        => $body,
        'imageUrl'    => $imageUrl,
        'source'      => mb_substr(trim((string) ($data['source'] ?? '')), 0, 255),
        'createdDate' => date('Y-m-d H:i:s'),
    ];

    $id = blog_insert($db, $row);
    $row['id'] = $id;
    api_success([
        'id'           => $id,
        'item'         => blog_shape($row),
        'image_error'  => $imageError,
        'image_model'  => $imageModel,
    ], 'Blog added');
}

function blog_edit($db, array $data): void
{
    $id = $data['id'] ?? null;
    if (!$id || !is_numeric($id)) {
        api_error('Valid id is required', 400);
    }
    $id = (int) $id;

    $db->query('SELECT id, title FROM blogs WHERE id = :id');
    $db->bind(':id', $id);
    if (!$db->execute() || !$db->stmt_fetch()) {
        api_error('Blog not found', 404);
    }

    $updates = [];
    if (array_key_exists('title', $data)) {
        $title = trim((string) $data['title']);
        if ($title === '') {
            api_error('Topic cannot be empty', 400);
        }
        if (mb_strlen($title) > 255) {
            api_error('Topic is too long (max 255 characters)', 400);
        }
        $updates['title'] = $title;
    }
    if (array_key_exists('heading', $data)) {
        $heading = trim((string) $data['heading']);
        if ($heading === '' && isset($updates['title'])) {
            $heading = $updates['title'];
        }
        if (mb_strlen($heading) > 255) {
            api_error('Heading is too long (max 255 characters)', 400);
        }
        $updates['heading'] = $heading;
    } elseif (isset($updates['title'])) {
        $updates['heading'] = $updates['title'];
    }
    if (array_key_exists('body', $data)) {
        $body = trim((string) $data['body']);
        if ($body === '') {
            api_error('Content cannot be empty', 400);
        }
        $updates['body'] = $body;
    }
    if (array_key_exists('imageUrl', $data)) {
        $updates['imageUrl'] = trim((string) $data['imageUrl']);
    }
    if (array_key_exists('source', $data)) {
        $updates['source'] = mb_substr(trim((string) $data['source']), 0, 255);
    }

    if ($updates === []) {
        api_error('No fields provided to update', 400);
    }

    if (!$db->update('blogs', $updates, ['id' => $id])) {
        api_error('Blog update failed', 500);
    }

    api_success(['id' => $id], 'Blog updated');
}

function blog_delete($db, array $data): void
{
    $id = $data['id'] ?? null;
    if (!$id || !is_numeric($id)) {
        api_error('Valid id is required', 400);
    }
    $id = (int) $id;
    if (!$db->delete('blogs', ['id' => $id])) {
        api_error('Blog not found or delete failed', 404);
    }
    api_success(['id' => $id], 'Blog deleted');
}

function blog_generate($db, array $data): void
{
    set_time_limit(240);

    $topic = trim((string) ($data['topic'] ?? ''));
    $site = trim((string) ($data['site'] ?? ''));
    $audience = trim((string) ($data['audience'] ?? ''));
    if ($site === '') {
        api_error('Site name is required', 400);
    }
    if (mb_strlen($site) > 200) {
        api_error('Site name must be 200 characters or fewer', 400);
    }
    if ($topic === '') {
        api_error('Blog topic is required', 400);
    }
    if (mb_strlen($topic) < 3) {
        api_error('Topic must be at least 3 characters', 400);
    }
    if (mb_strlen($topic) > 200) {
        api_error('Topic must be 200 characters or fewer', 400);
    }
    if (mb_strlen($audience) > 200) {
        api_error('Audience must be 200 characters or fewer', 400);
    }

    require_once __DIR__ . '/Gemini_Service.php';
    try {
        $gemini = new Gemini_Service();
    } catch (RuntimeException $e) {
        api_error('Gemini not configured: ' . $e->getMessage(), 503);
    }

    $prompt = blog_build_prompt($topic, $site, $audience);
    $result = null;
    $title = $heading = $body = $meta = '';
    $incomplete_reason = '';

    for ($attempt = 1; $attempt <= 2; $attempt++) {
        $use_completion = ($attempt > 1 && $body !== '' && $incomplete_reason !== ''
            && $incomplete_reason !== 'unreadable JSON'
            && $incomplete_reason !== 'missing title or body');

        $call_prompt = $use_completion
            ? blog_build_completion_prompt($topic, $site, $audience, $body, $incomplete_reason)
            : $prompt;

        $call_options = [
            'temperature'           => $attempt === 1 ? 0.65 : 0.4,
            'timeout_seconds'       => 90,
            'use_grounding'         => true,
            'max_output_tokens'     => 2048,
            'max_retries_per_model' => 1,
        ];
        $result = $gemini->generateWithSearch($call_prompt, $call_options);
        if (!$result['ok'] && blog_is_quota_error((string) ($result['error'] ?? ''))) {
            $call_options['use_grounding'] = false;
            $result = $gemini->generateWithSearch($call_prompt, $call_options);
        }

        if (!$result['ok']) {
            api_error('Failed to generate blog: ' . ($result['error'] ?? 'unknown Gemini error'), 502);
        }

        $parsed = blog_parse_response((string) ($result['text'] ?? ''));
        if ($parsed === null) {
            if ($attempt < 2) {
                $incomplete_reason = 'unreadable JSON';
                $body = '';
                continue;
            }
            api_error('Gemini returned an unreadable response. Please try again.', 502, [
                'raw_preview' => mb_substr((string) ($result['text'] ?? ''), 0, 400),
            ]);
        }

        $title = trim((string) ($parsed['title'] ?? $parsed['heading'] ?? ''));
        $heading = trim((string) ($parsed['heading'] ?? $title));
        $body = trim((string) ($parsed['body'] ?? ''));
        $meta = trim((string) ($parsed['meta_description'] ?? ''));

        if ($title === '' || $body === '') {
            if ($attempt < 2) {
                $incomplete_reason = 'missing title or body';
                $body = '';
                continue;
            }
            api_error('Generated blog is missing title or body. Please try again.', 502);
        }

        $body = blog_normalize_body($body);
        $check = blog_completeness_check($body);
        if ($check['ok']) {
            break;
        }

        $incomplete_reason = $check['reason'];
        if ($attempt >= 2) {
            api_error(
                'Generated blog appears incomplete (' . $incomplete_reason . '). Please try again.',
                502,
                ['raw_preview' => mb_substr($body, -280)]
            );
        }
    }

    if (mb_strlen($title) > 255) {
        $title = mb_substr($title, 0, 252) . '…';
    }
    if (mb_strlen($heading) > 255) {
        $heading = mb_substr($heading, 0, 252) . '…';
    }
    if ($meta !== '' && mb_strlen($meta) > 320) {
        $meta = mb_substr($meta, 0, 317) . '…';
    }

    $made = blog_make_image($topic, $site, $title . '. ' . mb_substr($body, 0, 500), $audience);
    $imageUrl = $made['url'];

    api_success([
        'topic'            => $topic,
        'site'             => $site,
        'audience'         => $audience,
        'title'            => $title,
        'heading'          => $heading !== '' ? $heading : $title,
        'body'             => $body,
        'meta_description' => $meta,
        'imageUrl'         => $imageUrl,
        'imagePreview'     => blog_preview_url($imageUrl),
        'image_error'      => $made['error'],
        'image_model'      => $made['model'],
        'word_count'       => str_word_count(strip_tags($body)),
        'source'           => 'AI-generated via Gemini',
        'grounded'         => (bool) ($call_options['use_grounding'] ?? true),
        'model_used'       => $result['model_used'] ?? null,
        'attempts'         => $result['attempts'] ?? null,
    ], 'Blog draft generated — review before posting');
}

function blog_post($db, array $data): void
{
    $title = trim((string) ($data['title'] ?? ''));
    $body = trim((string) ($data['body'] ?? ''));
    $heading = trim((string) ($data['heading'] ?? $title));
    $source = trim((string) ($data['source'] ?? 'AI-generated via Gemini'));
    $imageUrl = trim((string) ($data['imageUrl'] ?? ''));

    if ($title === '') {
        api_error('Title is required', 400);
    }
    if ($body === '') {
        api_error('Body content is required', 400);
    }
    if (mb_strlen($title) > 255) {
        api_error('Title is too long (max 255 characters)', 400);
    }
    if (mb_strlen($heading) > 255) {
        api_error('Heading is too long (max 255 characters)', 400);
    }
    if (mb_strlen($body) > 65535) {
        api_error('Body is too long', 400);
    }
    if ($heading === '') {
        $heading = $title;
    }
    $imageError = '';
    if ($imageUrl === '') {
        $made = blog_make_image($title, $heading, mb_substr($body, 0, 500), '');
        $imageUrl = $made['url'];
        $imageError = $made['error'];
    }

    $row = [
        'title'       => $title,
        'heading'     => $heading,
        'body'        => $body,
        'imageUrl'    => $imageUrl,
        'source'      => mb_substr($source, 0, 255),
        'createdDate' => date('Y-m-d H:i:s'),
    ];

    $id = blog_insert($db, $row);
    $row['id'] = $id;
    $db->query('SELECT id, title, heading, body, imageUrl, source, createdDate FROM blogs WHERE id = :id');
    $db->bind(':id', $id);
    $db->execute();
    $item = $db->stmt_fetch();

    api_success([
        'id'          => $id,
        'item'        => $item ? blog_shape($item) : blog_shape(array_merge(['id' => $id], $row)),
        'image_error' => $imageError,
    ], $imageError !== '' ? 'Blog posted. ' . $imageError : 'Blog posted successfully');
}

/**
 * Ask Gemini for a picture that matches the topic, then store the file locally.
 *
 * @return array{url:string, error:string, model:string}
 */
function blog_make_image(string $topic, string $site, string $detail, string $audience): array
{
    $topic = trim($topic);
    $site = trim($site);
    $detail = trim(preg_replace('/\s+/', ' ', $detail) ?? $detail);
    $audience = trim($audience);
    if ($topic === '' && $detail === '') {
        return ['url' => '', 'error' => 'Nothing to illustrate', 'model' => ''];
    }

    require_once __DIR__ . '/Gemini_Service.php';
    try {
        $gemini = new Gemini_Service();
    } catch (RuntimeException $e) {
        return ['url' => '', 'error' => $e->getMessage(), 'model' => ''];
    }

    $prompt = "Create one photorealistic blog hero photograph, landscape, no words, no letters, no logo, no watermark.\n"
        . 'Subject: ' . ($topic !== '' ? $topic : $detail) . ".\n";
    if ($site !== '') {
        $prompt .= 'The picture should fit a post on this site: ' . $site . ".\n";
    }
    if ($audience !== '') {
        $prompt .= 'Readers: ' . $audience . ".\n";
    }
    if ($detail !== '' && $detail !== $topic) {
        $prompt .= 'Details to show: ' . mb_substr($detail, 0, 400) . ".\n";
    }
    $prompt .= 'Show a specific real-world scene that matches the subject.';

    $result = $gemini->generateImage($prompt);
    if (empty($result['ok']) || empty($result['bytes'])) {
        $error = (string) ($result['error'] ?? 'Image generation failed');
        if (stripos($error, 'quota') !== false || stripos($error, 'rate limit') !== false) {
            $error = 'Gemini could not create a picture right now because the image quota is used up. Try again later.';
        }
        return ['url' => '', 'error' => $error, 'model' => ''];
    }

    $mime = (string) ($result['mime'] ?? 'image/png');
    $ext = 'png';
    if (str_contains($mime, 'jpeg') || str_contains($mime, 'jpg')) {
        $ext = 'jpg';
    } elseif (str_contains($mime, 'webp')) {
        $ext = 'webp';
    }

    $dir = dirname(__DIR__) . '/uploads';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return ['url' => '', 'error' => 'Could not create the uploads folder', 'model' => (string) ($result['model_used'] ?? '')];
    }

    $name = 'blog-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    $path = $dir . DIRECTORY_SEPARATOR . $name;
    if (file_put_contents($path, $result['bytes']) === false) {
        return ['url' => '', 'error' => 'Could not save the generated image', 'model' => (string) ($result['model_used'] ?? '')];
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $origin = ($https ? 'https' : 'http') . '://' . $host;

    return [
        'url'   => $origin . blog_app_base_path() . '/uploads/' . $name,
        'error' => '',
        'model' => (string) ($result['model_used'] ?? ''),
    ];
}

/**
 * Web path of the Blog Studio folder (e.g. "/Blog_Studio"), worked out from the
 * running script, so image URLs work whatever the folder is called.
 */
function blog_app_base_path(): string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $base = rtrim(str_replace('\\', '/', dirname($script)), '/');
    return ($base === '.' || $base === '/') ? '' : $base;
}

function blog_is_quota_error(string $err): bool
{
    return stripos($err, 'quota') !== false
        || stripos($err, 'rate limit') !== false
        || stripos($err, 'RESOURCE_EXHAUSTED') !== false;
}

function blog_escape_prompt(string $value): string
{
    return str_replace(['\\', '"'], ['\\\\', '\\"'], $value);
}

function blog_build_prompt(string $topic, string $site, string $audience): string
{
    $safe_topic = blog_escape_prompt($topic);
    $safe_site = blog_escape_prompt($site);
    $audience_line = $audience !== ''
        ? 'AUDIENCE: "' . blog_escape_prompt($audience) . '"'
        : 'AUDIENCE: the readers of that site. Infer them from the site and the topic.';

    return <<<PROMPT
You are a staff writer for the site named below. Write a blog post that belongs on THAT site. Follow the topic and the readers. Do not add a subject the site did not ask for.

SITE: "{$safe_site}"
{$audience_line}
TOPIC: "{$safe_topic}"

Use web search only for one or two credible facts if needed. Prefer named sources when citing numbers. If search is unavailable, write from the topic without inventing statistics.

HARD LENGTH LIMIT (non-negotiable):
- Body must be AT MOST 300 words (target 250–300). Count carefully before finishing.
- Prefer finishing early over cutting off. NEVER stop mid-sentence.
- Do not attempt a long essay. Write a short, complete piece that fits this limit.

REQUIRED STRUCTURE (compact but COMPLETE — all parts must appear):
1) Hook (2–3 short sentences) that fits this site. State the reader's situation immediately. Do NOT open with "The rapid ascent..." or "In today's digital landscape..."
2) Why it matters to this site's readers (2–4 sentences). Stay inside the topic.
3) One concrete example (2–3 sentences) drawn from the topic, not from a default industry.
4) What to do (3–5 short bullets): practical steps for this audience.
5) Closing (1–2 sentences) + Key takeaways (3–4 short bullets). The last bullet must be a finished sentence.

WRITING RULES:
- Write in the voice of the named site. Do not mention any other company.
- Short sentences. Short paragraphs (1–3 sentences).
- Plain language. Avoid buzzwords (unprecedented, transformative, harnessing, digital transformation, reshaped the landscape).
- Statistics: only if sourced; otherwise omit. Never invent numbers.
- Plain-text subheadings on their own line (no markdown #). No HTML.
- Stay on the named site and topic.

COMPLETENESS CHECK before you finish:
- Word count of body ≤ 300?
- Every sentence finished? Closing + Key takeaways present and complete?
- Would this post make sense on the named site?
If any answer is no, revise until all are yes. Do not return a partial article.

CRITICAL JSON RULES:
- Return ONLY one JSON object — no markdown fences, no commentary
- Escape newlines inside strings as \\n and quotes as \\"

Return ONLY valid JSON:
{
  "title": "Specific headline (max 90 characters)",
  "heading": "Display headline (may match title)",
  "body": "Complete article ≤300 words, ending with Key takeaways bullets",
  "meta_description": "120-160 character SEO summary"
}
PROMPT;
}

function blog_build_completion_prompt(string $topic, string $site, string $audience, string $partial_body, string $reason): string
{
    $safe_topic = blog_escape_prompt($topic);
    $safe_site = blog_escape_prompt($site);
    $safe_audience = $audience !== '' ? blog_escape_prompt($audience) : 'readers of that site';
    $safe_reason = blog_escape_prompt($reason);
    $excerpt = mb_substr($partial_body, 0, 2000);
    $safe_excerpt = blog_escape_prompt($excerpt);

    return <<<PROMPT
Rewrite a COMPLETE short blog post for the site "{$safe_site}" on "{$safe_topic}".
Readers: {$safe_audience}.
Stay on that site's subject. Do not add a subject the site did not ask for.

Previous draft failed: {$safe_reason}

Prior draft (use only as reference — rewrite to fit the limit):
"""
{$safe_excerpt}
"""

HARD RULES:
- Body AT MOST 300 words (target 250–300). Count words.
- Must be complete: hook, why it matters to these readers, one example from the topic, action bullets, closing + Key takeaways (3–4 bullets).
- NEVER end mid-sentence. Prefer a shorter finished piece over a longer incomplete one.
- Short sentences, plain language, no buzzwords, no HTML/markdown fences.

Return ONLY valid JSON (escape newlines as \\n):
{
  "title": "...",
  "heading": "...",
  "body": "Complete finished article ≤300 words with Key takeaways",
  "meta_description": "..."
}
PROMPT;
}

function blog_completeness_check(string $body): array
{
    $trimmed = trim($body);
    $word_count = str_word_count(strip_tags($trimmed));

    if ($word_count < 150) {
        return ['ok' => false, 'reason' => 'too short (' . $word_count . ' words)'];
    }
    if ($word_count > 300) {
        return ['ok' => false, 'reason' => 'over 300 words (' . $word_count . ' words)'];
    }

    $lines = preg_split("/\r\n|\n|\r/", $trimmed) ?: [];
    $last = '';
    for ($i = count($lines) - 1; $i >= 0; $i--) {
        $candidate = trim($lines[$i]);
        if ($candidate !== '') {
            $last = $candidate;
            break;
        }
    }

    if ($last === '') {
        return ['ok' => false, 'reason' => 'empty body'];
    }

    $ends_ok = (bool) preg_match('/[.!?…]"?$/u', $last)
        || (bool) preg_match('/^[-•*]\s+.+\.$/u', $last);

    if (preg_match('/\b(term|such as|including|and|or|the|to|of|for|with|a|an)\s*$/iu', $last)) {
        $ends_ok = false;
    }
    if (preg_match('/[,:;–—\-]\s*$/u', $last)) {
        $ends_ok = false;
    }
    if (!$ends_ok) {
        return ['ok' => false, 'reason' => 'ends mid-sentence'];
    }

    $lower = mb_strtolower($trimmed);
    $has_takeaways = str_contains($lower, 'key takeaway') || str_contains($lower, 'key takeaways')
        || str_contains($lower, 'takeaways');
    $has_actions = (bool) preg_match('/^[-•*]\s+/mu', $trimmed)
        || (bool) preg_match('/\b(should|must|need to|recommend)\b/u', $lower);

    if (!$has_takeaways && !$has_actions) {
        return ['ok' => false, 'reason' => 'missing takeaways or recommendations'];
    }

    return ['ok' => true, 'reason' => ''];
}

function blog_parse_response(string $text): ?array
{
    $text = trim($text);
    if ($text === '') {
        return null;
    }

    if (preg_match('/^```(?:json)?\s*\r?\n?(.*?)\r?\n?```\s*$/is', $text, $m)) {
        $text = trim($m[1]);
    } else {
        $text = preg_replace('/^```(?:json)?\s*/i', '', $text);
        $text = preg_replace('/\s*```\s*$/', '', (string) $text);
        $text = trim((string) $text);
    }

    $json = blog_extract_json_object($text);
    if ($json === null) {
        return null;
    }

    $decoded = json_decode($json, true);
    if (is_array($decoded)) {
        return $decoded;
    }

    $decoded = json_decode(blog_repair_json_strings($json), true);
    if (is_array($decoded)) {
        return $decoded;
    }

    return blog_extract_fields_fallback($json);
}

function blog_extract_json_object(string $text): ?string
{
    $start = strpos($text, '{');
    if ($start === false) {
        return null;
    }

    $depth = 0;
    $in_string = false;
    $escape = false;
    $len = strlen($text);

    for ($i = $start; $i < $len; $i++) {
        $ch = $text[$i];
        if ($in_string) {
            if ($escape) {
                $escape = false;
                continue;
            }
            if ($ch === '\\') {
                $escape = true;
                continue;
            }
            if ($ch === '"') {
                $in_string = false;
            }
            continue;
        }
        if ($ch === '"') {
            $in_string = true;
            continue;
        }
        if ($ch === '{') {
            $depth++;
            continue;
        }
        if ($ch === '}') {
            $depth--;
            if ($depth === 0) {
                return substr($text, $start, $i - $start + 1);
            }
        }
    }

    return substr($text, $start);
}

function blog_repair_json_strings(string $json): string
{
    $out = '';
    $in_string = false;
    $escape = false;
    $len = strlen($json);

    for ($i = 0; $i < $len; $i++) {
        $ch = $json[$i];
        if ($in_string) {
            if ($escape) {
                $out .= $ch;
                $escape = false;
                continue;
            }
            if ($ch === '\\') {
                $out .= $ch;
                $escape = true;
                continue;
            }
            if ($ch === '"') {
                $out .= $ch;
                $in_string = false;
                continue;
            }
            if ($ch === "\n") {
                $out .= '\\n';
                continue;
            }
            if ($ch === "\r") {
                $out .= '\\r';
                continue;
            }
            if ($ch === "\t") {
                $out .= '\\t';
                continue;
            }
            if (ord($ch) < 32) {
                continue;
            }
            $out .= $ch;
            continue;
        }
        if ($ch === '"') {
            $in_string = true;
        }
        $out .= $ch;
    }

    return $out;
}

function blog_extract_fields_fallback(string $text): ?array
{
    $fields = [];
    foreach (['title', 'heading', 'body', 'meta_description'] as $key) {
        $pattern = '/"' . preg_quote($key, '/') . '"\s*:\s*"((?:\\\\.|[^"\\\\])*)"/s';
        if (preg_match($pattern, $text, $m)) {
            $fields[$key] = stripcslashes($m[1]);
        }
    }
    if (empty($fields['title']) && empty($fields['heading'])) {
        return null;
    }
    if (empty($fields['body'])) {
        return null;
    }
    return $fields;
}

function blog_normalize_body(string $body): string
{
    $body = str_replace(["\r\n", "\r"], "\n", $body);
    $body = preg_replace("/\n{3,}/", "\n\n", $body);
    return trim((string) $body);
}
