<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/Database.php';
require_once __DIR__ . '/lib/Sites.php';
require_once __DIR__ . '/lib/Blog_API.php';

blog_studio_require_access();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '', true);
if (!is_array($data)) {
    $data = [];
}

$type = (string) ($_GET['type'] ?? $data['type'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method !== 'POST' && !in_array($type, ['meta', 'list'], true)) {
    api_error('Method not allowed', 405);
}

switch ($type) {
    case 'meta':         blog_meta(); break;
    case 'sites':        sites_list_api(); break;
    case 'sites_save':   sites_save_api($data); break;
    case 'sites_remove': sites_remove_api($data); break;
}

[$db, $data] = sites_open($data);

switch ($type) {
    case 'list':     blog_list($db); break;
    case 'add':      blog_add($db, $data); break;
    case 'edit':     blog_edit($db, $data); break;
    case 'delete':   blog_delete($db, $data); break;
    case 'generate': blog_generate($db, $data); break;
    case 'post':     blog_post($db, $data); break;
    default:
        api_error("Unknown operation: '$type'", 400);
}
