<?php

use Wireprobe\Companion\Tests\Tools\FrameScrub;
use Wireprobe\Companion\Tests\Tools\Scrub;

/** A recording shaped like the panel peer writes one, with the application's names and values in it. */
function frameRecording(): array
{
    $payload = json_decode((string) file_get_contents(__DIR__.'/../../contract/tests/fixtures/companion/valid/v4-update.json'), true);
    $snapshot = [
        'id' => 'Xk2pQ9aZ', 'name' => 'orders.invoice-list', 'parentId' => null, 'order' => 0,
        'state' => [
            'customerEmail' => 'maria.papadaki@example.gr',
            'invoiceTotal' => 1250.75,
            'pageNumber' => 3,
            'selectedCustomer' => ['customerName' => 'Papadaki Maria', 'vatNumber' => '099887766'],
            'archived' => false,
            'notesField' => null,
            'attachments' => ['__lw_stub' => true, 'type' => 'array', 'size' => 40960, 'path' => 'attachments', 'reason' => 'size', 'preview' => 'Array(214) invoice-scan.pdf'],
        ],
        'badges' => ['selectedCustomer' => 'Customer', 'createdAt' => 'Carbon'],
        'descriptor' => 'div#invoice-list.panel',
    ];

    return [
        'meta' => ['app' => 'field-app', 'url' => 'https://acme-invoicing.ddev.site/invoices/2024?customer=maria', 'recorded_at' => '2026-11-06T10:00:00+02:00', 'mystery' => 'dropped'],
        'frames' => [
            ['pv' => 1, 'kind' => 'agent:announce', 'data' => ['sessionId' => 's-1', 'livewireVersion' => 4, 'alpineVersion' => '3.15.0', 'bundleBytes' => 254792]],
            ['pv' => 1, 'kind' => 'sync:full', 'data' => ['sessionId' => 's-1', 'throughSeq' => 0, 'events' => [], 'components' => [$snapshot]]],
            ['pv' => 1, 'kind' => 'evt', 'data' => ['sessionId' => 's-1', 'seq' => 1, 'events' => [
                ['type' => 'commit:start', 'ts' => 101.5, 'commitId' => 'c-1', 'componentId' => 'Xk2pQ9aZ', 'componentName' => 'orders.invoice-list'],
                ['type' => 'action:start', 'ts' => 101.6, 'actionId' => 'a-1', 'commitId' => 'c-1', 'componentId' => 'Xk2pQ9aZ', 'method' => 'sendReminder', 'params' => ['maria.papadaki@example.gr', 42]],
                ['type' => 'request:start', 'ts' => 102, 'requestId' => 'r-1', 'uri' => 'https://acme-invoicing.ddev.site/livewire-3f9a2c/update', 'method' => 'POST', 'payloadBytes' => 2048, 'degraded' => false,
                    'headers' => [['name' => 'X-Csrf-Token', 'value' => 'secrettokenvalue']],
                    'entries' => [['componentId' => 'Xk2pQ9aZ', 'name' => 'orders.invoice-list', 'commitIds' => ['c-1'], 'bytes' => 900,
                        'data' => ['selectedCustomer' => [['customerName' => 'Papadaki Maria'], ['s' => 'mdl', 'class' => 'App\\Models\\Customer', 'key' => 5512]]],
                        'updates' => ['selectedCustomer.customerName' => 'Papadaki Maria'],
                        'calls' => [['method' => 'sendReminder', 'params' => ['maria.papadaki@example.gr']]]]]],
                ['type' => 'request:success', 'ts' => 140, 'requestId' => 'r-1', 'status' => 200, 'durationMs' => 38, 'responseBytes' => 5120, 'degraded' => false,
                    'entries' => [['componentId' => 'Xk2pQ9aZ', 'name' => 'orders.invoice-list', 'bytes' => 4800,
                        'effects' => ['dirty' => ['invoiceTotal'], 'returns' => ['reminder queued for Papadaki'],
                            'dispatches' => [['name' => 'invoice-reminded', 'params' => ['customerEmail' => 'maria.papadaki@example.gr']]]],
                        'htmlExcerpt' => '<div wire:id="Xk2pQ9aZ" class="invoice-row"><span title="Papadaki Maria">Papadaki Maria owes 1250.75</span></div>',
                        'redirect' => '/invoices/2024/reminders']]],
                ['type' => 'pro:data', 'ts' => 141, 'phase' => 'update', 'payloadId' => 'p-1', 'requestId' => 'r-1', 'bytes' => 3000, 'data' => $payload],
                ['type' => 'component:state', 'ts' => 142, 'component' => $snapshot, 'futureField' => 'maria.papadaki@example.gr'],
                ['type' => 'future:event', 'ts' => 143, 'secret' => 'maria.papadaki@example.gr'],
            ]]],
            ['pv' => 1, 'kind' => 'cmd:result', 'data' => ['value' => 'maria.papadaki@example.gr']],
        ],
    ];
}

/** @return list<string> every string and key anywhere in a tree */
function frameStrings(mixed $node): array
{
    if (is_string($node)) {
        return [$node];
    }
    if (! is_array($node)) {
        return [];
    }
    $out = [];
    foreach ($node as $k => $v) {
        if (is_string($k)) {
            $out[] = $k;
        }
        array_push($out, ...frameStrings($v));
    }

    return $out;
}

it('keeps the protocol structure: kinds, types, ids, sequence, timestamps, sizes and statuses', function () {
    $out = (new FrameScrub(new Scrub('salt')))->recording(frameRecording());
    $events = $out['frames'][2]['data']['events'];

    expect(array_column($out['frames'], 'kind'))->toBe(['agent:announce', 'sync:full', 'evt'])
        ->and($out['frames'][0]['data'])->toBe(['sessionId' => 's-1', 'livewireVersion' => 4, 'alpineVersion' => '3.15.0', 'bundleBytes' => 254792])
        ->and(array_column($events, 'type'))->toBe(['commit:start', 'action:start', 'request:start', 'request:success', 'pro:data', 'component:state'])
        ->and(array_column($events, 'ts'))->toBe([101.5, 101.6, 102, 140, 141, 142])
        ->and($events[2]['requestId'])->toBe('r-1')
        ->and($events[2]['method'])->toBe('POST')
        ->and($events[2]['payloadBytes'])->toBe(2048)
        ->and($events[2]['headers'][0]['name'])->toBe('X-Csrf-Token')
        ->and($events[3]['status'])->toBe(200)
        ->and($events[3]['entries'][0]['bytes'])->toBe(4800)
        ->and(array_keys($events[3]['entries'][0]['effects']))->toBe(['dirty', 'returns', 'dispatches'])
        ->and($events[4]['payloadId'])->toBe('p-1')
        ->and($events[5]['component']['id'])->toBe('Xk2pQ9aZ')
        ->and(array_values($events[5]['component']['state'])[6])->toMatchArray(['__lw_stub' => true, 'type' => 'array', 'size' => 40960, 'reason' => 'size'])
        ->and($events[5]['component']['badges'])->toContain('Carbon');
});

it('leaves none of the application\'s names or values anywhere in the output', function () {
    $out = (new FrameScrub(new Scrub('salt')))->recording(frameRecording());
    $text = implode("\n", frameStrings($out));

    foreach (['maria', 'Maria', 'Papadaki', 'papadaki', 'acme', 'invoicing', 'customerEmail', 'invoiceTotal', 'selectedCustomer',
        'customerName', 'sendReminder', 'invoice-list', 'Customer', 'secrettokenvalue', 'reminder', 'invoice-reminded', '099887766',
        '1250.75', '5512', 'invoice-scan'] as $original) {
        expect(str_contains($text, $original))->toBeFalse("{$original} survived");
    }
});

it('maps one name to one replacement across snapshots, commits, requests and effects', function () {
    $out = (new FrameScrub(new Scrub('salt')))->recording(frameRecording());
    $component = $out['frames'][1]['data']['components'][0];
    $events = $out['frames'][2]['data']['events'];
    $properties = array_keys($component['state']);

    expect($events[0]['componentName'])->toBe($component['name'])
        ->and($events[2]['entries'][0]['name'])->toBe($component['name'])
        ->and($events[5]['component'])->toBe($component)
        ->and($events[1]['method'])->toBe($events[2]['entries'][0]['calls'][0]['method'])
        ->and($events[3]['entries'][0]['effects']['dirty'][0])->toBe($properties[1])
        ->and(array_key_first($events[2]['entries'][0]['updates']))->toStartWith($properties[3].'.')
        ->and(array_key_first($events[2]['entries'][0]['data']))->toBe($properties[3])
        ->and($events[1]['params'][0])->toBe($component['state']['customerEmail'] ?? $component['state'][$properties[0]]);
});

it('keeps lengths, character classes, number types and Livewire\'s synthesizer keys', function () {
    $out = (new FrameScrub(new Scrub('salt')))->recording(frameRecording());
    $state = $out['frames'][1]['data']['components'][0]['state'];
    $values = array_values($state);
    $tuple = $out['frames'][2]['data']['events'][2]['entries'][0]['data'];
    $tuple = reset($tuple);

    expect(strlen($values[0]))->toBe(strlen('maria.papadaki@example.gr'))
        ->and($values[0])->toMatch('/^[a-z]{5}\.[a-z]{8}@[a-z]{7}\.[a-z]{2}$/')
        ->and($values[1])->toBeFloat()
        ->and($values[2])->toBe(3)
        ->and($values[4])->toBeFalse()
        ->and($values[5])->toBeNull()
        ->and($tuple[1]['s'])->toBe('mdl')
        ->and($tuple[1]['class'])->toStartWith('App\\Models\\')
        ->and($tuple[1]['key'])->toBeInt()
        ->and(strlen((string) $tuple[1]['key']))->toBe(4);
});

it('keeps tag and attribute names and URL structure, and the Livewire update path', function () {
    $out = (new FrameScrub(new Scrub('salt')))->recording(frameRecording());
    $events = $out['frames'][2]['data']['events'];
    $html = $events[3]['entries'][0]['htmlExcerpt'];

    expect($html)->toMatch('/^<div wire:id="[A-Za-z0-9]{8}" class="[a-z]+-[a-z]+"><span title="[A-Z][a-z]+ [A-Z][a-z]+">[A-Z][a-z]+ [A-Z][a-z]+ [a-z]+ \d+\.\d+<\/span><\/div>$/')
        ->and(strlen($html))->toBe(strlen('<div wire:id="Xk2pQ9aZ" class="invoice-row"><span title="Papadaki Maria">Papadaki Maria owes 1250.75</span></div>'))
        ->and($events[2]['uri'])->toMatch('#^https://[a-z]+-[a-z]+\.ddev\.site/livewire-3f9a2c/update$#')
        ->and($events[3]['entries'][0]['redirect'])->toMatch('#^/[a-z]+/\d{4}/[a-z]+$#')
        ->and($out['meta']['url'])->toMatch('#^https://[a-z]+-[a-z]+\.ddev\.site/[a-z]+/\d{4}\?[a-z]+=[a-z]+$#');
});

it('scrubs the companion payload inside pro:data as a payload capture is scrubbed', function () {
    $fixture = frameRecording()['frames'][2]['data']['events'][4]['data'];
    $out = (new FrameScrub(new Scrub('salt')))->recording(frameRecording());

    // A fresh instance with the same salt maps the same originals to the same names, but the
    // recording's earlier events have taken names first, so compare shape, not text.
    $payload = $out['frames'][2]['data']['events'][4]['data'];
    expect($payload['v'])->toBe($fixture['v'])
        ->and(array_keys($payload))->toBe(array_keys($fixture))
        ->and(count($payload['components']))->toBe(count($fixture['components']))
        ->and($payload['components'][0]['name'])->not->toBe($fixture['components'][0]['name']);
});

it('drops and counts every frame kind, event type and field it does not know', function () {
    $frames = new FrameScrub(new Scrub('salt'));
    $out = $frames->recording(frameRecording());

    expect($frames->dropped())->toBe([
        'component:state.futureField' => 1,
        'event.future:event' => 1,
        'frame.cmd:result' => 1,
        'meta.mystery' => 1,
    ])->and(json_encode($out))->not->toContain('futureField');
});

it('reports no leak on its own output, and counts a planted original', function () {
    $scrub = new Scrub('salt');
    $frames = new FrameScrub($scrub);
    $frames->recording(frameRecording());

    expect($scrub->leaksIn($frames->surface()))->toBe(0)
        ->and($scrub->leaksIn([...$frames->surface(), 'note: Papadaki']))->toBeGreaterThan(0);
});

it('maps an application data attribute\'s name, and keeps HTML, Livewire and Alpine names', function () {
    $frames = new FrameScrub(new Scrub('salt'));
    $html = $frames->html('<label for="email"><strong data-relayed x-show="open" wire:model.live="customerEmail" disabled>3 pings</strong></label>');

    expect($html)->toStartWith('<label for="')
        ->and($html)->toContain('<strong data-')
        ->and($html)->toContain(' x-show="')
        ->and($html)->toContain(' wire:model.live="')
        ->and($html)->toContain(' disabled>')
        ->and($html)->toEndWith('</strong></label>')
        ->and($html)->not->toContain('relayed')
        ->and($html)->not->toContain('customerEmail')
        ->and($html)->not->toContain('pings')
        ->and(strlen($html))->toBe(strlen('<label for="email"><strong data-relayed x-show="open" wire:model.live="customerEmail" disabled>3 pings</strong></label>'));
});

it('writes an empty object-typed field back as an object, not a list', function () {
    $recording = frameRecording();
    $recording['frames'][1]['data']['components'][0]['badges'] = [];
    $recording['frames'][2]['data']['events'][2]['entries'][0]['updates'] = [];
    $json = json_encode((new FrameScrub(new Scrub('salt')))->recording($recording));

    expect($json)->toContain('"badges":{}')
        ->and($json)->toContain('"updates":{}');
});

it('keeps Livewire\'s own headers, methods and the extension\'s html size', function () {
    $recording = frameRecording();
    $start = &$recording['frames'][2]['data']['events'][2];
    $start['headers'][] = ['name' => 'X-Livewire', 'value' => '1'];
    $start['entries'][0]['calls'][] = ['method' => '__dispatch', 'params' => ['invoice-reminded', ['customerEmail' => 'maria.papadaki@example.gr']]];
    $start['entries'][0]['calls'][] = ['method' => '$refresh', 'params' => []];
    $recording['frames'][2]['data']['events'][3]['entries'][0]['effects']['htmlBytes'] = 1388;
    unset($start);
    $events = (new FrameScrub(new Scrub('salt')))->recording($recording)['frames'][2]['data']['events'];

    expect($events[2]['headers'][1])->toBe(['name' => 'X-Livewire', 'value' => '1'])
        ->and($events[2]['headers'][0]['value'])->not->toBe('secrettokenvalue')
        ->and(array_column($events[2]['entries'][0]['calls'], 'method'))->toContain('__dispatch', '$refresh')
        ->and($events[2]['entries'][0]['calls'][1]['params'][0])->toBe($events[3]['entries'][0]['effects']['dispatches'][0]['name'])
        ->and($events[3]['entries'][0]['effects']['htmlBytes'])->toBe(1388);
});

it('keeps an empty object anywhere in a value tree as an object', function () {
    $json = json_encode(['meta' => ['app' => 'x'], 'frames' => [['pv' => 1, 'kind' => 'evt', 'data' => ['sessionId' => 's', 'seq' => 1, 'events' => [
        ['type' => 'component:state', 'ts' => 1, 'component' => ['id' => 'a', 'name' => 'list', 'parentId' => null, 'order' => 0,
            'state' => ['rows' => [['meta' => new stdClass, 'tags' => []]], 'filters' => new stdClass], 'badges' => new stdClass]],
    ]]]]]);
    $out = json_encode((new FrameScrub(new Scrub('salt')))->recording(FrameScrub::decode((string) $json)));

    expect(substr_count((string) $out, '{}'))->toBe(3)
        ->and($out)->toContain('[]');
});
