<?php
/**
 * Blog Studio — standalone config.
 * This file is server-only. Do not print it or send it to the browser.
 */

date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/lib/load_env.php';
load_env_file(__DIR__ . DIRECTORY_SEPARATOR . '.env');

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');

define('GEMINI_API_KEY', env_string('GEMINI_API_KEY'));
define('GEMINI_MODEL', 'gemini-2.5-flash');
define('GEMINI_TIMEOUT', 30);

require_once __DIR__ . '/lib/Access.php';
