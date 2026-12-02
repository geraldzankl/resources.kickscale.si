<?php
declare(strict_types=1);

/**
 * Kickscale onboarding link-only collaboration API.
 * Storage is ALWAYS outside the published document root, including the Git deploy.
 * Whoever holds the random 160-bit link can read and edit the checklist.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');

function answer(int $status, array $response): void {
    http_response_code($status);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function storage_dir(): string {
    $root = realpath(dirname(__DIR__));
    if ($root === false) answer(503, ['ok' => false, 'error' => 'Storage unavailable.']);
    $configured = getenv('KICKSCALE_ONBOARDING_DATA_DIR');
    $dir = is_string($configured) && $configured !== ''
        ? $configured
        : dirname($root) . DIRECTORY_SEPARATOR . '.kickscale-onboarding-private';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        answer(503, ['ok' => false, 'error' => 'Secure checklist storage is not writable on this hosting account.']);
    }
    $real = realpath($dir);
    if ($real === false || $real === $root || str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
        answer(503, ['ok' => false, 'error' => 'Secure checklist storage must be outside the public webroot.']);
    }
    if (!is_writable($real)) answer(503, ['ok' => false, 'error' => 'Secure checklist storage is not writable.']);
    return $real;
}
const FILE_PREFIX = "<?php http_response_code(404); exit; ?>\n";
function decode_file(string $contents): ?array {
    if (!str_starts_with($contents, FILE_PREFIX)) return null;
    $value = json_decode(substr($contents, strlen(FILE_PREFIX)), true);
    return is_array($value) ? $value : null;
}
function read_file_locked(string $path): ?array {
    if (!is_file($path)) return null;
    $fp = @fopen($path, 'rb');
    if ($fp === false) return null;
    if (!flock($fp, LOCK_SH)) { fclose($fp); return null; }
    $raw = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return is_string($raw) ? decode_file($raw) : null;
}
function write_locked($fp, array $data): bool {
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) return false;
    $body = FILE_PREFIX . $json;
    rewind($fp);
    if (!ftruncate($fp, 0)) return false;
    $length = strlen($body);
    $position = 0;
    while ($position < $length) {
        $written = fwrite($fp, substr($body, $position));
        if ($written === false || $written === 0) return false;
        $position += $written;
    }
    return fflush($fp);
}
function get_record(string $directory, string $key): array {
    if (!preg_match('/^([a-z0-9][a-z0-9-]{0,62})-([a-f0-9]{40})$/D', $key, $matches)) {
        answer(404, ['ok' => false, 'error' => 'Checklist not found.']);
    }
    return [$directory . '/' . $matches[2] . '.php', $matches[1], $matches[2]];
}
function validate_record(?array $record, string $slug, string $id): array {
    if ($record === null || !hash_equals((string)($record['id'] ?? ''), $id)
        || !hash_equals((string)($record['slug'] ?? ''), $slug)) {
        answer(404, ['ok' => false, 'error' => 'Checklist not found.']);
    }
    return $record;
}
function validated_task(string $id): bool {
    if (!preg_match('/^(admin|lead|users|gate)-([1-9][0-9]?)$/D', $id, $m)) return false;
    $limits = ['admin' => 20, 'lead' => 10, 'users' => 13, 'gate' => 12];
    return (int)$m[2] <= $limits[$m[1]];
}
function valid_origin(): bool {
    $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin === '') return true;
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $originHost = strtolower((string)(parse_url($origin, PHP_URL_HOST) ?? ''));
    $host = preg_replace('/:\d+$/', '', $host);
    return $originHost !== '' && hash_equals($host, $originHost);
}
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
if (!in_array($method, ['GET', 'POST'], true)) answer(405, ['ok' => false, 'error' => 'Method not allowed.']);
$directory = storage_dir();
if ($method === 'GET') {
    $key = (string)($_GET['key'] ?? '');
    [$path, $slug, $id] = get_record($directory, $key);
    $record = validate_record(read_file_locked($path), $slug, $id);
    answer(200, [
        'ok' => true,
        'name' => $record['name'],
        'key' => $key,
        'tasks' => $record['tasks'] ?? new stdClass(),
        'decision' => (string)($record['decision'] ?? '0'),
        'signoff' => (string)($record['signoff'] ?? ''),
        'revision' => (int)($record['revision'] ?? 0),
        'updatedAt' => $record['updatedAt'] ?? null,
    ]);
}
if (!valid_origin()) answer(403, ['ok' => false, 'error' => 'This request must originate from the same website.']);
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 16000) answer(413, ['ok' => false, 'error' => 'Request too large.']);
if (!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) {
    answer(415, ['ok' => false, 'error' => 'JSON body required.']);
}
$raw = file_get_contents('php://input');
if (!is_string($raw) || strlen($raw) > 16000) answer(413, ['ok' => false, 'error' => 'Request too large.']);
$input = json_decode($raw, true);
if (!is_array($input)) answer(400, ['ok' => false, 'error' => 'Invalid JSON.']);
$action = (string)($input['action'] ?? '');
if ($action === 'create') {
    $name = trim((string)($input['name'] ?? ''));
    $name = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $name) ?? '';
    $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    if (strlen($name) < 2 || strlen($name) > 140 || !preg_match('/[\p{L}\p{N}]/u', $name)) {
        answer(400, ['ok' => false, 'error' => 'Please enter a customer name (2–140 characters).']);
    }
    $ascii = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) : $name;
    $slug = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', (string)$ascii), '-'));
    $slug = rtrim(substr($slug ?: 'kunde', 0, 42), '-');
    if ($slug === '') $slug = 'customer';
    $language = (($input['lang'] ?? '') === 'de') ? 'de' : 'en';

    // Limit public anonymous checklist creation to reduce storage abuse.
    $lock = @fopen($directory . '/.creation.lock', 'c+');
    if ($lock === false || !flock($lock, LOCK_EX)) answer(503, ['ok' => false, 'error' => 'Could not reserve checklist creation.']);
    $ratePath = $directory . '/.create-rate.php';
    $rate = read_file_locked($ratePath) ?? [];
    $now = time();
    $ip = hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    foreach ($rate as $hash => $timestamps) {
        if (!is_array($timestamps)) { unset($rate[$hash]); continue; }
        $rate[$hash] = array_values(array_filter($timestamps, static fn($t) => is_numeric($t) && $t > $now - 3600));
        if (!$rate[$hash]) unset($rate[$hash]);
    }
    if (count($rate[$ip] ?? []) >= 15) {
        flock($lock, LOCK_UN); fclose($lock);
        answer(429, ['ok' => false, 'error' => 'Too many new checklists. Please try again later.']);
    }

    $id = bin2hex(random_bytes(20)); // 160 random bits; cannot feasibly be guessed.
    $path = $directory . '/' . $id . '.php';
    $fp = @fopen($path, 'x');
    if ($fp === false) {
        flock($lock, LOCK_UN); fclose($lock);
        answer(503, ['ok' => false, 'error' => 'Could not create secure checklist storage.']);
    }
    @chmod($path, 0600);
    $record = [
        'id' => $id,
        'slug' => $slug,
        'name' => $name,
        'tasks' => new stdClass(),
        'decision' => '0',
        'signoff' => '',
        'revision' => 0,
        'createdAt' => gmdate('c'),
        'updatedAt' => gmdate('c'),
    ];
    $ok = write_locked($fp, $record);
    fclose($fp);
    if (!$ok) {
        @unlink($path);
        flock($lock, LOCK_UN); fclose($lock);
        answer(503, ['ok' => false, 'error' => 'Checklist storage could not be saved.']);
    }
    $rate[$ip][] = $now;
    $rf = @fopen($ratePath, 'c+');
    if ($rf !== false) { flock($rf, LOCK_EX); write_locked($rf, $rate); flock($rf, LOCK_UN); fclose($rf); @chmod($ratePath,0600); }
    flock($lock, LOCK_UN); fclose($lock);
    $key = $slug . '-' . $id;
    answer(201, ['ok' => true, 'name' => $name, 'key' => $key, 'path' => '/' . $language . '/onboarding/' . $key . '/']);
}
if ($action !== 'update') answer(400, ['ok' => false, 'error' => 'Unsupported action.']);
$key = (string)($input['key'] ?? '');
[$path, $slug, $id] = get_record($directory, $key);
if (!is_file($path)) answer(404, ['ok' => false, 'error' => 'Checklist not found.']);
$fp = @fopen($path, 'r+');
if ($fp === false) answer(503, ['ok' => false, 'error' => 'Checklist unavailable.']);
if (!flock($fp, LOCK_EX)) { fclose($fp); answer(503, ['ok' => false, 'error' => 'Checklist is temporarily locked.']); }
$contents = stream_get_contents($fp);
$record = validate_record(is_string($contents) ? decode_file($contents) : null, $slug, $id);
$field = (string)($input['field'] ?? '');
$value = $input['value'] ?? '';
if (!is_string($value)) answer(400, ['ok' => false, 'error' => 'Invalid value.']);
if ($field === 'task-status' || $field === 'task-note') {
    $taskId = (string)($input['taskId'] ?? '');
    if (!validated_task($taskId)) answer(400, ['ok' => false, 'error' => 'Invalid task.']);
    if (!is_array($record['tasks'] ?? null)) $record['tasks'] = [];
    if (!isset($record['tasks'][$taskId]) || !is_array($record['tasks'][$taskId])) $record['tasks'][$taskId] = [];
    if ($field === 'task-status') {
        if (!in_array($value, ['open','done','blocked'], true)) answer(400, ['ok' => false, 'error' => 'Invalid status.']);
        $record['tasks'][$taskId]['status'] = $value;
    } else {
        if (strlen($value) > 5000) answer(400, ['ok' => false, 'error' => 'Note is too long.']);
        $record['tasks'][$taskId]['note'] = $value;
    }
} elseif ($field === 'decision') {
    if (!in_array($value, ['0','1','2','3'], true)) answer(400, ['ok' => false, 'error' => 'Invalid decision.']);
    $record['decision'] = $value;
} elseif ($field === 'signoff') {
    if (strlen($value) > 5000) answer(400, ['ok' => false, 'error' => 'Note is too long.']);
    $record['signoff'] = $value;
} else {
    answer(400, ['ok' => false, 'error' => 'Unsupported field.']);
}
$record['revision'] = (int)($record['revision'] ?? 0) + 1;
$record['updatedAt'] = gmdate('c');
$ok = write_locked($fp, $record);
flock($fp, LOCK_UN);
fclose($fp);
if (!$ok) answer(503, ['ok' => false, 'error' => 'Change could not be saved.']);
answer(200, ['ok' => true, 'revision' => $record['revision'], 'updatedAt' => $record['updatedAt']]);
