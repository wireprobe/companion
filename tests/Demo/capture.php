<?php

// Runs inside a demo container (php reads it from stdin; scripts/demo-compare): GET /harbor on a fresh
// session, then one real Livewire update per fixture action. Prints one JSON line
// per request: {"label":…, "status":…, "payload":…}.
$base = 'http://127.0.0.1:8080';
$jar = [];
function req($method, $url, $headers = [], $body = null)
{
    global $jar;
    $cookie = implode('; ', array_map(fn ($k, $v) => "$k=$v", array_keys($jar), $jar));
    $ctx = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", array_merge($headers, $cookie ? ["Cookie: $cookie"] : [])), 'content' => $body ?? '', 'ignore_errors' => true]]);
    $out = file_get_contents($url, false, $ctx);
    $h = [];
    foreach ($http_response_header as $line) {
        if (! str_contains($line, ':')) {
            $h['status'] = $line;

            continue;
        }
        [$k, $v] = array_map('trim', explode(':', $line, 2));
        $h[strtolower($k)] = $v;
        if (strtolower($k) === 'set-cookie') {
            [$pair] = explode(';', $v);
            [$ck, $cv] = explode('=', $pair, 2);
            $jar[$ck] = $cv;
        }
    }

    return [$h, $out];
}
function emit($label, $h, $payload)
{
    echo json_encode(['label' => $label, 'status' => $h['status'], 'payload' => $payload], JSON_UNESCAPED_SLASHES)."\n";
}

[$h, $html] = req('GET', "$base/harbor");
preg_match_all('#<script type="application/json" data-wireprobe>(.*?)</script>#s', $html, $m);
emit('boot', $h, count($m[1]) === 1 ? json_decode($m[1][0], true) : ['blocks' => count($m[1])]);

preg_match('#data-csrf="([^"]+)"#', $html, $c);
preg_match('#data-update-uri="([^"]+)"#', $html, $u);
$uri = $base.parse_url(html_entity_decode($u[1]), PHP_URL_PATH);
preg_match_all('#wire:snapshot="([^"]+)"#', $html, $all);
$snapshots = [];
foreach ($all[1] as $raw) {
    $snap = html_entity_decode($raw, ENT_QUOTES);
    $snapshots[json_decode($snap, true)['memo']['name']] ??= $snap;
}

$actions = [
    ['update', 'ship-log', [], 'countCargo'],
    ['update-rename', 'ship-editor', ['name' => 'ab'], 'rename'],
    ['update-provision', 'harbor-master', [], 'provision'],
    ['update-audit', 'ship-log', [], 'audit'],
    ['update-notify', 'harbor-master', [], 'notify'],
    ['update-port', 'voyage-board', ['port' => 'Piraeus'], null],
];
foreach ($actions as [$label, $name, $updates, $method]) {
    $calls = $method ? [['path' => '', 'method' => $method, 'params' => [], 'metadata' => (object) []]] : [];
    [$h, $out] = req('POST', $uri, ['Content-Type: application/json', 'X-Livewire: 1'], json_encode(['_token' => $c[1], 'components' => [['snapshot' => $snapshots[$name], 'updates' => (object) $updates, 'calls' => $calls]]]));
    $json = json_decode($out, true);
    $keys = array_keys($json ?? []);
    emit($label, $h + ['last_key' => end($keys)], $json['__wireprobe'] ?? ['missing' => substr($out, 0, 300)]);
}
