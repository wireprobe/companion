<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Wireprobe\Companion\Channels\DocumentChannel;
use Wireprobe\Companion\Support\Current;

/*
 * A request that cannot carry a payload is not collected (M6.4, the user's call): not a
 * Livewire update and asking for JSON — a DataTables or API call. The payload rides only in
 * an HTML document or a Livewire update, so collecting for one was pure cost (+1–3 ms a call
 * on a field app).
 */

function requestWith(array $headers): Request
{
    $request = Request::create('/anything', 'GET');
    foreach ($headers as $name => $value) {
        $request->headers->set($name, $value);
    }

    return $request;
}

it('collects for documents, Livewire updates and navigate fetches, not for JSON calls', function () {
    expect(DocumentChannel::collects(requestWith(['Accept' => 'text/html,application/xhtml+xml'])))->toBeTrue()
        ->and(DocumentChannel::collects(requestWith([])))->toBeTrue()
        ->and(DocumentChannel::collects(requestWith(['X-Livewire' => '1', 'Accept' => 'application/json'])))->toBeTrue()
        ->and(DocumentChannel::collects(requestWith(['X-Livewire-Navigate' => '', 'Accept' => '*/*'])))->toBeTrue()
        ->and(DocumentChannel::collects(requestWith(['Accept' => 'application/json'])))->toBeFalse()
        ->and(DocumentChannel::collects(requestWith(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => '*/*'])))->toBeFalse();
});

it('records no query for a JSON request, and records them for the same request as a page', function () {
    $this->bootWith(environment: 'local');
    $run = function (array $headers) {
        $request = requestWith($headers);
        $seen = null;
        app(DocumentChannel::class)->handle($request, function () use (&$seen) {
            DB::select('select 1');
            DB::select('select 2');
            $state = Current::state();
            $seen = ['collecting' => $state->collecting, 'rows' => count($state->queries->rows ?? [])];

            return response('{}', 200, ['Content-Type' => 'application/json']);
        });

        return $seen;
    };

    expect($run(['Accept' => 'application/json']))->toBe(['collecting' => false, 'rows' => 0])
        ->and($run(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => '*/*']))->toBe(['collecting' => false, 'rows' => 0]);

    $page = $run(['Accept' => 'text/html']);
    expect($page['collecting'])->toBeTrue()->and($page['rows'])->toBeGreaterThanOrEqual(2);

    $update = $run(['X-Livewire' => '1', 'Accept' => 'application/json']);
    expect($update['collecting'])->toBeTrue()->and($update['rows'])->toBeGreaterThanOrEqual(2);
});

it('says in wireprobe:status what it does not collect', function () {
    useEnvironment('local');
    Artisan::call('wireprobe:status');

    expect(Artisan::output())->toContain('Not collected: a request that asks for JSON and is not a Livewire update');
});
