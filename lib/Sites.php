<?php
/**
 * Sites Blog Studio can publish to.
 * A site is set up when its MySQL database has a blogs table
 * that the website already reads.
 */

function sites_file(): string
{
    return dirname(__DIR__) . '/sites.json';
}

function sites_all(): array
{
    $path = sites_file();
    if (!is_file($path)) {
        return [];
    }
    $decoded = json_decode((string) file_get_contents($path), true);
    if (!is_array($decoded)) {
        return [];
    }
    $sites = [];
    foreach ($decoded as $row) {
        if (!is_array($row) || empty($row['id']) || empty($row['database'])) {
            continue;
        }
        $sites[] = sites_shape($row);
    }
    return $sites;
}

function sites_shape(array $row): array
{
    return [
        'id'       => (string) $row['id'],
        'name'     => (string) ($row['name'] ?? $row['id']),
        'database' => (string) $row['database'],
        'website'  => (string) ($row['website'] ?? ''),
    ];
}

function sites_find(string $id): ?array
{
    foreach (sites_all() as $site) {
        if ($site['id'] === $id) {
            return $site;
        }
    }
    return null;
}

function sites_write(array $sites): void
{
    $json = json_encode(array_values($sites), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        api_error('Could not save the site list', 500);
    }
    if (file_put_contents(sites_file(), $json . "\n", LOCK_EX) === false) {
        api_error('Could not save the site list', 500);
    }
}

function sites_slug(string $name): string
{
    $slug = strtolower(trim($name));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');
    return $slug !== '' ? $slug : 'site';
}

function sites_database_name_ok(string $name): bool
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
        return false;
    }
    $blocked = ['mysql', 'information_schema', 'performance_schema', 'sys'];
    return !in_array(strtolower($name), $blocked, true);
}

function sites_connect(array $site): Database
{
    require_once __DIR__ . '/Database.php';
    try {
        return new Database([
            'host'  => DB_HOST,
            'user'  => DB_USER,
            'pass'  => DB_PASS,
            'name'  => $site['database'],
            'quiet' => true,
        ]);
    } catch (RuntimeException $e) {
        api_error($e->getMessage() . '. Check that this database exists in MySQL.', 400);
    }
}

function sites_prepare(Database $db): void
{
    $db->query("SHOW TABLES LIKE 'blogs'");
    if (!$db->execute()) {
        api_error('Could not read that database', 500);
    }
    $exists = (bool) $db->stmt_fetch();
    if (!$exists) {
        $db->query(
            "CREATE TABLE `blogs` (
                `id` int NOT NULL,
                `title` varchar(255) NOT NULL,
                `heading` varchar(255) NOT NULL,
                `body` text NOT NULL,
                `imageUrl` text NOT NULL,
                `source` varchar(255) NOT NULL,
                `createdDate` datetime NOT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        if (!$db->execute()) {
            api_error('Could not create the blogs table: ' . $db->lastError, 500);
        }
        return;
    }

    $db->query('SHOW COLUMNS FROM `blogs`');
    if (!$db->execute()) {
        api_error('Could not read the blogs table', 500);
    }
    $columns = [];
    foreach ($db->stmt_fetch_all() ?: [] as $col) {
        $columns[] = strtolower((string) ($col['Field'] ?? ''));
    }
    foreach (['id', 'title', 'heading', 'body', 'imageurl', 'source', 'createddate'] as $needed) {
        if (!in_array($needed, $columns, true)) {
            api_error('That database has a blogs table, but it is missing the ' . $needed . ' column the website expects.', 400);
        }
    }
}

function sites_list_api(): void
{
    api_success(['sites' => sites_all()], 'OK');
}

function sites_save_api(array $data): void
{
    $name = trim((string) ($data['name'] ?? ''));
    $database = trim((string) ($data['database'] ?? ''));
    $website = trim((string) ($data['website'] ?? ''));
    $id = trim((string) ($data['id'] ?? ''));

    if ($name === '' || mb_strlen($name) > 120) {
        api_error('Enter a site name', 400);
    }
    if (!sites_database_name_ok($database)) {
        api_error('Enter the MySQL database name this website already uses. Letters, numbers, and underscores only.', 400);
    }
    if (mb_strlen($website) > 200) {
        api_error('Website label is too long', 400);
    }

    if ($id === '') {
        $id = sites_slug($name);
        $base = $id;
        $n = 2;
        while (sites_find($id) !== null) {
            $id = $base . '-' . $n;
            $n++;
        }
    } elseif (!preg_match('/^[a-z0-9-]+$/', $id)) {
        api_error('Invalid site id', 400);
    }

    $site = sites_shape([
        'id'       => $id,
        'name'     => $name,
        'database' => $database,
        'website'  => $website,
    ]);

    $db = sites_connect($site);
    sites_prepare($db);

    $sites = sites_all();
    $replaced = false;
    foreach ($sites as $i => $existing) {
        if ($existing['id'] === $id) {
            $sites[$i] = $site;
            $replaced = true;
            break;
        }
    }
    if (!$replaced) {
        $sites[] = $site;
    }
    sites_write($sites);
    api_success(['site' => $site], 'Site is ready. Posts to it go into its blogs table.');
}

function sites_remove_api(array $data): void
{
    $id = trim((string) ($data['id'] ?? ''));
    if ($id === '' || sites_find($id) === null) {
        api_error('Site not found', 404);
    }
    $sites = array_values(array_filter(sites_all(), static function ($site) use ($id) {
        return $site['id'] !== $id;
    }));
    sites_write($sites);
    api_success(['id' => $id], 'Site removed from Blog Studio. Its existing posts were left in place.');
}

function sites_open(array $data): array
{
    $id = trim((string) ($data['site_id'] ?? ''));
    if ($id === '') {
        api_error('Select a site first', 400);
    }
    $site = sites_find($id);
    if ($site === null) {
        api_error('That site is not set up', 404);
    }
    $db = sites_connect($site);
    $data['site'] = $site['name'];
    return [$db, $data, $site];
}
