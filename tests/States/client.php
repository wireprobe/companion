<?php

// Runs inside the state-captures skeleton's container, against `artisan serve` on :8000.
// Usage: php client.php local|staging — writes captures/<label>.json, each {meta, payload}.
$phase = $argv[1] ?? 'local';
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

function save(string $label, string $state, string $channel, string $method, string $path, int $status, mixed $payload): void
{
    @mkdir('captures');
    $meta = ['label' => $label, 'state' => $state, 'source' => 'synthetic app, real emission', 'captured_at' => date(DATE_RFC3339_EXTENDED), 'channel' => $channel, 'method' => $method, 'path' => $path, 'status' => $status];
    file_put_contents("captures/{$label}.json", json_encode(['meta' => $meta, 'payload' => $payload], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)."\n");
}

/** @return array{0: array<string, mixed>|null, 1: string} the page's payload and its HTML */
function page(string $label, string $state, string $path): array
{
    global $base;
    [$status, $html] = req('GET', $base.$path);
    preg_match('#<script type="application/json" data-wireprobe>(.*?)</script>#s', $html, $block);
    $payload = isset($block[1]) ? json_decode($block[1], true) : null;
    save($label, $state, 'document', 'GET', $path, $status, $payload);

    return [$payload, $html];
}

function update(string $label, string $state, string $html, string $component, array $updates, string $call): void
{
    global $base;
    preg_match('#data-csrf="([^"]+)"#', $html, $csrf);
    preg_match('#data-update-uri="([^"]+)"#', $html, $uri);
    $snapshot = null;
    preg_match_all('#wire:snapshot="([^"]+)"#', $html, $all);
    foreach ($all[1] as $raw) {
        $decoded = html_entity_decode($raw, ENT_QUOTES);
        if ((json_decode($decoded, true)['memo']['name'] ?? null) === $component) {
            $snapshot = $decoded;
        }
    }
    $path = (string) parse_url(html_entity_decode($uri[1] ?? '/livewire/update'), PHP_URL_PATH);
    [$status, $out] = req('POST', $base.$path, ['Content-Type: application/json', 'X-Livewire: 1'], (string) json_encode([
        '_token' => $csrf[1] ?? '',
        'components' => [['snapshot' => (string) $snapshot, 'updates' => (object) $updates, 'calls' => [['path' => '', 'method' => $call, 'params' => []]]]],
    ]));
    save($label, $state, 'update', 'POST', $path, $status, json_decode($out, true)['__wireprobe'] ?? null);
}

if ($phase === 'local') {
    [, $html] = page('variants', 'one shape over 26 values: variants list capped, counts exact; N+1 suspected; repeated query', '/states/variants');
    update('variants-update', 'the same component on an update: hydrate, action, render', $html, 'states.variants', [], 'refresh');
    page('across', 'twenty children each loading their own row: N+1 across components; one lookup repeated across components', '/states/across');
    page('across-capped', 'two children sharing 22 shapes: cross-component list capped', '/states/capped');
    page('withheld', 'a table withheld by application rule, credential columns read and written, an invalid withheld_tables entry', '/states/withheld');
    page('fault', 'the query collector disabled itself after an injected fault', '/states/fault');
    page('clipped', 'a binding and a statement shortened, bindings past the list cap', '/states/clipped');
    page('many', 'more components than the payload lists', '/states/many');
    page('rows', 'more statement shapes in one component than the payload lists', '/states/rows');
    page('quiet', 'a component that runs no query', '/states/quiet');
    [, $html] = page('form', 'the form before saving', '/states/form');
    update('form-update', 'validation past the list cap, a message quoting another field, a job, a mail and a notification', $html, 'states.form', ['kind' => 'cargo'], 'save');
} else {
    [, $html] = page('staging-variants', 'a non-local environment, admitted by the gate', '/states/variants');
    update('staging-variants-update', 'a non-local environment on an update', $html, 'states.variants', [], 'refresh');
}
echo "{$phase} captured\n";
