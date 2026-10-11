<?php

// Runs inside a skeleton lane's container, against `artisan serve` on :8000:
// one page load and one Livewire update; writes both payloads to payloads.jsonl.
$base = 'http://127.0.0.1:8000';
$jar = [];
function req(string $method, string $url, array $headers = [], ?string $body = null): array
{
    global $jar;
    $cookie = implode('; ', array_map(fn ($k, $v) => "$k=$v", array_keys($jar), $jar));
    $ctx = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", array_merge($headers, $cookie ? ["Cookie: $cookie"] : [])), 'content' => $body ?? '', 'ignore_errors' => true]]);
    $out = (string) @file_get_contents($url, false, $ctx);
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

[$status, $html] = req('GET', "$base/lane");
preg_match('#<script type="application/json" data-wireprobe>(.*?)</script>#s', $html, $block);
preg_match('#data-csrf="([^"]+)"#', $html, $csrf);
preg_match('#data-update-uri="([^"]+)"#', $html, $uri);
preg_match('#wire:snapshot="([^"]+)"#', $html, $snapshot);
$lines = [json_encode(['what' => 'page', 'status' => $status, 'payload' => isset($block[1]) ? json_decode($block[1]) : null])];

$path = parse_url(html_entity_decode($uri[1] ?? '/livewire/update'), PHP_URL_PATH);
[$status, $out] = req('POST', $base.$path, ['Content-Type: application/json', 'X-Livewire: 1'], json_encode([
    '_token' => $csrf[1] ?? '',
    'components' => [['snapshot' => html_entity_decode($snapshot[1] ?? '', ENT_QUOTES), 'updates' => ['email' => 'not-an-email'], 'calls' => [['path' => '', 'method' => 'work', 'params' => []]]]],
]));
$json = json_decode($out);
$lines[] = json_encode(['what' => 'update', 'status' => $status, 'last_key' => is_object($json) ? array_key_last(get_object_vars($json)) : null, 'payload' => $json->__wireprobe ?? null]);

file_put_contents('payloads.jsonl', implode("\n", $lines)."\n");
echo "page and update captured\n";
