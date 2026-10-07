<?php

/** The framework's database drivers for session, cache and queue: every credential table in play. */
/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function databaseDrivers(array $extra = []): array
{
    return [
        'session.driver' => 'database',
        'cache.default' => 'database',
        'cache.stores.database' => ['driver' => 'database', 'table' => 'cache', 'connection' => null, 'lock_connection' => null],
        'queue.default' => 'database',
        'queue.connections.database' => ['driver' => 'database', 'table' => 'jobs', 'queue' => 'default', 'retry_after' => 90],
    ] + $extra;
}

/**
 * @param  list<array<string, mixed>>  $rows
 * @return array<string, mixed>
 */
function withheldFor(array $rows, string $table): array
{
    foreach ($rows as $row) {
        if (($row['table'] ?? null) === $table) {
            return $row;
        }
    }

    throw new RuntimeException("no withheld row for {$table}");
}

it('withholds the session lookup on an ordinary request, keeping its literal-free SQL and its counts', function () {
    $this->bootWith(databaseDrivers(), 'local');
    $payload = bootPayload($this, 'fixture-sleeper');

    // The handler reads the session at the start and again in write(): one id, twice.
    $session = withheldFor($payload['queries'], 'sessions');
    expect($session)->toMatchArray(['withheld' => 'credentials', 'count' => 2, 'distinct' => 1])
        ->and($session)->not->toHaveKeys(['variants', 'phase'])
        ->and($session['sql'])->toContain('"sessions"')
        ->and(contractErrors($payload))->toBeNull();
});

it('withholds a cache write and a queued job, inside the component that caused them', function () {
    $this->bootWith(databaseDrivers(), 'local');
    $dock = componentNamed(updatePayload($this, 'fixture-dock', calls: ['provision']), 'fixture-dock');

    expect(withheldFor($dock['queries'], 'cache'))->toMatchArray(['withheld' => 'credentials', 'phase' => 'call'])
        ->and(withheldFor($dock['queries'], 'jobs'))->toMatchArray(['withheld' => 'credentials', 'phase' => 'call'])
        ->and(json_encode($dock['queries']))->not->toContain('fixture-key');
});

it('withholds an application\'s table as its own rule — plain, joined, in a subquery, and raw', function () {
    $this->bootWith(['wireprobe.withheld_tables' => ['api_keys', 'not a table']], 'local');
    $payload = updatePayload($this, 'fixture-dock', calls: ['keys']);
    $rows = componentNamed($payload, 'fixture-dock')['queries'];

    $appRule = array_values(array_filter($rows, fn ($r) => ($r['withheld'] ?? null) === 'app_rule'));
    expect($appRule)->toHaveCount(4)
        ->and(collect($appRule)->pluck('table')->unique()->all())->toBe(['api_keys'])
        ->and(json_encode($rows))->not->toContain('sk-test');

    // The raw statement carries its literal, so its SQL text is withheld too.
    expect(collect($appRule)->filter(fn ($r) => ! isset($r['sql'])))->toHaveCount(1);

    // A table that merely has a column named token is untouched.
    expect(collect($rows)->first(fn ($r) => str_contains($r['sql'] ?? '', '"posts"')))->toHaveKey('variants');

    expect(collect($payload['notes'])->firstWhere('code', 'withheld_table_invalid')['reason'])->toContain('not a table');
});

it('follows a renamed session table with nothing added to withheld_tables', function () {
    $this->bootWith(databaseDrivers(['session.table' => 'web_sessions']), 'local');

    expect(withheldFor(bootPayload($this, 'fixture-sleeper')['queries'], 'web_sessions'))->toMatchArray(['withheld' => 'credentials']);
});

it('withholds the remember-token writes of a login and a logout, whole, with the column named', function () {
    $this->bootWith(databaseDrivers(), 'local');
    $dock = componentNamed(updatePayload($this, 'fixture-dock', calls: ['login']), 'fixture-dock');

    $token = withheldFor($dock['queries'], 'users');
    expect($token)->toMatchArray(['withheld' => 'credentials', 'column' => 'remember_token', 'count' => 2])
        ->and($token)->not->toHaveKey('variants')
        ->and($token['sql'])->toContain('"remember_token"');
});

it('withholds a registration insert for its password column, and leaves a plain lookup alone', function () {
    $this->bootWith(databaseDrivers(), 'local');
    $rows = componentNamed(updatePayload($this, 'fixture-dock', calls: ['register']), 'fixture-dock')['queries'];

    expect(withheldFor($rows, 'users'))->toMatchArray(['withheld' => 'credentials', 'column' => 'password'])
        ->and(collect($rows)->first(fn ($r) => str_contains($r['sql'] ?? '', 'where "email" = ?'))['variants'][0]['bindings'])
        ->toBe(['new@example.test']);
});

it('keeps the counters exact on a withheld row', function () {
    $this->bootWith(databaseDrivers(), 'local');
    $payload = bootPayload($this, 'fixture-fleet');

    expect($payload['request']['queries']['count'])->toBeGreaterThan(19)
        ->and(withheldFor($payload['queries'], 'sessions')['time_ms'])->toBeGreaterThanOrEqual(0);
});
