<?php
/*
 * aprs-status.php: on-demand status check for the KJ7T LightAPRS digi & iGate.
 *
 * The status page at https://kj7t.github.io/kj7t-lightaprs/ calls this only
 * when a visitor clicks "Check now". Nothing polls aprs.fi in the background.
 *
 * - Always asks aprs.fi about the same two names (KJ7T, KJ7T-IG). Takes no input.
 * - Reuses an answer for 10 minutes, so repeat clicks don't hit aprs.fi.
 * - Backs off exponentially if aprs.fi fails, and serves the last good answer.
 * - The API key lives in KEY_FILE, outside the web folder. Use your own key:
 *   https://aprs.fi/page/api
 *
 * Status data courtesy of aprs.fi (https://aprs.fi/).
 * MIT license. https://github.com/KJ7T/kj7t-lightaprs
 */
declare(strict_types=1);

const STATION        = 'KJ7T';
const IGATE_OBJECT   = 'KJ7T-IG';
const KEY_FILE       = '/etc/kj7t/aprsfi.key';
const CACHE_DIR      = '/var/cache/kj7t-aprs';
const CACHE_TTL      = 600;     // seconds to reuse an answer
const BACKOFF_MAX    = 3600;    // longest wait after repeated failures
const ALLOWED_ORIGIN = 'https://kj7t.github.io';
const USER_AGENT     = 'kj7t-lightaprs-status/1.1 (+https://kj7t.github.io/kj7t-lightaprs/)';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('Access-Control-Allow-Origin: ' . ALLOWED_ORIGIN);
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'GET only']);
    exit;
}

$cacheFile = CACHE_DIR . '/status.json';
$stateFile = CACHE_DIR . '/state.json';
$lockFile  = CACHE_DIR . '/lock';

function read_json(string $file): array {
    $raw = @file_get_contents($file);
    $data = $raw === false ? null : json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function write_json(string $file, array $data): void {
    $tmp = $file . '.tmp';
    file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    rename($tmp, $file);
}

function reply(array $status, string $source, ?string $note = null): void {
    $status['source'] = $source;           // "aprs.fi", "cache", or "stale"
    if ($note !== null) $status['note'] = $note;
    $status['credit'] = 'Status data courtesy of aprs.fi';
    echo json_encode($status, JSON_UNESCAPED_SLASHES);
    exit;
}

function last_igate(string $path): ?string {
    $parts = array_map('trim', explode(',', $path));
    foreach ($parts as $i => $p) {
        if (strncmp($p, 'qA', 2) === 0 && isset($parts[$i + 1])) return $parts[$i + 1];
    }
    return null;
}

// One request at a time does the work; others wait for it, then read its answer.
$lock = fopen($lockFile, 'c');
if ($lock === false) {
    http_response_code(500);
    echo json_encode(['error' => 'cache folder not writable']);
    exit;
}
flock($lock, LOCK_EX);

$now    = time();
$cached = read_json($cacheFile);

// 1. A recent answer is reused as-is.
if (!empty($cached['checked']) && $now - (int)$cached['checked'] < CACHE_TTL) {
    reply($cached, 'cache');
}

// 2. After failures, wait out the backoff before asking aprs.fi again.
$state = read_json($stateFile);
if (!empty($state['next_try']) && $now < (int)$state['next_try']) {
    if ($cached) reply($cached, 'stale', 'aprs.fi did not answer recently; showing the last good check.');
    http_response_code(503);
    echo json_encode(['error' => 'aprs.fi unavailable, try again later']);
    exit;
}

// 3. Ask aprs.fi.
$key = trim((string)@file_get_contents(KEY_FILE));
$entries = null;
$error = 'no API key';
if ($key !== '') {
    $url = 'https://api.aprs.fi/api/get?' . http_build_query([
        'name'   => STATION . ',' . IGATE_OBJECT,
        'what'   => 'loc',
        'apikey' => $key,
        'format' => 'json',
    ]);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_USERAGENT      => USER_AGENT,
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $data = is_string($body) ? json_decode($body, true) : null;
    if ($code === 200 && is_array($data) && ($data['result'] ?? '') === 'ok') {
        $entries = [];
        foreach ($data['entries'] ?? [] as $e) $entries[$e['name'] ?? ''] = $e;
    } else {
        $error = is_array($data) ? (string)($data['description'] ?? 'bad answer') : "HTTP $code";
    }
}

if ($entries === null) {
    $fails = (int)($state['fails'] ?? 0) + 1;
    write_json($stateFile, [
        'fails'    => $fails,
        'next_try' => $now + min(60 * (2 ** ($fails - 1)), BACKOFF_MAX),
        'error'    => $error,
    ]);
    if ($cached) reply($cached, 'stale', 'aprs.fi did not answer; showing the last good check.');
    http_response_code(503);
    echo json_encode(['error' => 'aprs.fi unavailable, try again later']);
    exit;
}

// 4. Build the answer. RF keeps its last value unless the newest KJ7T packet
//    was heard over the air (qAR / qAO), so an internet-only packet can't fake it.
$rf = $cached['rf'] ?? new stdClass();
$ig = $cached['igate'] ?? new stdClass();

if (isset($entries[STATION])) {
    $s = $entries[STATION];
    $path  = (string)($s['path'] ?? '');
    $heard = (int)($s['lasttime'] ?? $s['time'] ?? 0);
    if (preg_match('/\bqA[RrOo]\b/', $path) && $heard > (int)(((array)$rf)['last_heard'] ?? 0)) {
        $rf = ['last_heard' => $heard, 'via' => last_igate($path), 'path' => $path];
    }
}
if (isset($entries[IGATE_OBJECT])) {
    $o = $entries[IGATE_OBJECT];
    $heard = (int)($o['lasttime'] ?? $o['time'] ?? 0);
    if ($heard > (int)(((array)$ig)['last_heard'] ?? 0)) {
        $ig = ['last_heard' => $heard, 'path' => (string)($o['path'] ?? '')];
    }
}

$status = [
    'station'      => STATION,
    'igate_object' => IGATE_OBJECT,
    'checked'      => $now,
    'rf'           => $rf,
    'igate'        => $ig,
];
write_json($cacheFile, $status);
@unlink($stateFile);
reply($status, 'aprs.fi');
