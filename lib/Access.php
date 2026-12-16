<?php
/**
 * Access control for Blog Studio.
 *
 * - If APP_PASSWORD is set in .env, every request (page and API) needs
 *   HTTP Basic Auth with APP_USER / APP_PASSWORD.
 * - If APP_PASSWORD is empty, only requests from this machine (localhost)
 *   are allowed, so the tool is safe to run locally with no setup.
 */

function blog_studio_is_local_request(): bool
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return in_array($ip, ['127.0.0.1', '::1'], true);
}

function blog_studio_deny(int $code, string $message, bool $challenge = false): void
{
    if ($challenge) {
        header('WWW-Authenticate: Basic realm="Blog Studio", charset="UTF-8"');
    }
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
}

function blog_studio_require_access(): void
{
    $password = env_string('APP_PASSWORD');

    if ($password === '') {
        if (!blog_studio_is_local_request()) {
            blog_studio_deny(403, 'Blog Studio only accepts local requests. Set APP_PASSWORD in .env to allow remote access.');
        }
        return;
    }

    $user = env_string('APP_USER');
    if ($user === '') {
        $user = 'admin';
    }

    $givenUser = (string) ($_SERVER['PHP_AUTH_USER'] ?? '');
    $givenPass = (string) ($_SERVER['PHP_AUTH_PW'] ?? '');

    // Some PHP setups (CGI/FPM) don't fill PHP_AUTH_*; read the raw header instead.
    if ($givenUser === '') {
        $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (stripos($header, 'Basic ') === 0) {
            $decoded = base64_decode(substr($header, 6), true);
            if ($decoded !== false && str_contains($decoded, ':')) {
                [$givenUser, $givenPass] = explode(':', $decoded, 2);
            }
        }
    }

    if (!hash_equals($user, $givenUser) || !hash_equals($password, $givenPass)) {
        blog_studio_deny(401, 'Authentication required.', true);
    }
}
