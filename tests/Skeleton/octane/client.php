<?php

// Runs inside an Octane lane's container against one worker on :8000 and
// records each response's payload, in order, to octane.jsonl.
$base = 'http://127.0.0.1:8000';
$jar = [];
function req(string $method, string $path, array $headers = [], ?string $body = null): array
{
    global $jar, $base;
    $cookie = implode('; ', array_map(fn ($k, $v) => "$k=$v", array_keys($jar), $jar));
    $ctx = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", array_merge($headers, $cookie ? ["Cookie: $cookie"] : [])), 'content' => $body ?? '', 'ignore_errors' => true]]);
    $out = (string) @file_get_contents($base.$path, false, $ctx);
    $status = 0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+ (\d+)#', $line, $m)) {
            $status = (int) $m[1];
        } elseif (stripos($line, 'set-cookie:') === 0) {
            [$pair] = explode(';', trim(substr($line, 11)));
            [$k, $v] = explode('=', $pair, 2);
            $jar[$k] = $v;
        }
    }

    return [$status, $out];
}
function block(string $html): mixed
{
    return preg_match('#<script type="application/json" data-wireprobe>(.*?)</script>#s', $html, $m) ? json_decode($m[1]) : null;
}

$log = [];
$allow = ['X-Allow: 1'];

[$s, $html] = req('GET', '/octane/alloc?mb=64', $allow);
$log[] = ['step' => 'first request: a fault, and 64 MiB', 'status' => $s, 'payload' => block($html)];

[$s, $html] = req('GET', '/lane', $allow);
$log[] = ['step' => 'second request, same worker', 'status' => $s, 'payload' => block($html)];

[$s, $html] = req('GET', '/lane');
$log[] = ['step' => 'a request the gate refuses', 'status' => $s, 'payload' => block($html)];

[$s, $html] = req('GET', '/lane', $allow);
$log[] = ['step' => 'admitted again', 'status' => $s, 'payload' => block($html)];
preg_match('#data-csrf="([^"]+)"#', $html, $csrf);
preg_match('#data-update-uri="([^"]+)"#', $html, $uri);
preg_match('#wire:snapshot="([^"]+)"#', $html, $snapshot);

[$s, $out] = req('POST', parse_url(html_entity_decode($uri[1] ?? '/livewire/update'), PHP_URL_PATH), array_merge($allow, ['Content-Type: application/json', 'X-Livewire: 1']), json_encode([
    '_token' => $csrf[1] ?? '',
    'components' => [['snapshot' => html_entity_decode($snapshot[1] ?? '', ENT_QUOTES), 'updates' => ['email' => 'x'], 'calls' => [['path' => '', 'method' => 'work', 'params' => []]]]],
]));
$json = json_decode($out);
$log[] = ['step' => 'a Livewire update', 'status' => $s, 'last_key' => is_object($json) ? array_key_last(get_object_vars($json)) : null, 'payload' => $json->__wireprobe ?? null];

[$s, $state] = req('GET', '/octane/state');
$log[] = ['step' => 'the worker\'s registrations', 'status' => $s, 'state' => json_decode($state)];

file_put_contents('octane.jsonl', implode("\n", array_map('json_encode', $log))."\n");
echo "octane sequence captured\n";
