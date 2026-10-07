<?php

use Wireprobe\Companion\Queries\Classifier;
use Wireprobe\Companion\Queries\CredentialTables;
use Wireprobe\Companion\Queries\SqlScanner;
use Wireprobe\Companion\Tests\TestCase;

uses(TestCase::class);

function classify(string $sql, string $driver = 'sqlite', string $prefix = ''): ?array
{
    return app(Classifier::class)->classify(SqlScanner::scan($sql, $driver), $prefix);
}

it('pins the framework defaults', function () {
    expect(CredentialTables::DEFAULTS)->toBe([
        'sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs', 'job_batches', 'password_reset_tokens',
        'notifications', 'personal_access_tokens', 'oauth_access_tokens', 'oauth_refresh_tokens',
        'oauth_auth_codes', 'oauth_clients', 'oauth_personal_access_clients', 'oauth_device_codes',
    ]);
});

it('withholds any reference to a framework table', function (string $sql) {
    expect(classify($sql))->toMatchArray(['withheld' => 'credentials', 'table' => 'sessions']);
})->with([
    'from' => ['select * from "sessions" where "id" = ?'],
    'into' => ['insert into "sessions" ("id") values (?)'],
    'update' => ['update "sessions" set "payload" = ?'],
    'join' => ['select * from users join sessions on sessions.user_id = users.id'],
    'subquery' => ['select * from users where id in (select user_id from sessions)'],
]);

it('applies the connection prefix', function () {
    expect(classify('select * from "app_sessions"', prefix: 'app_'))->toMatchArray(['table' => 'sessions']);
});

it('keeps the SQL only when it is literal-free', function () {
    expect(classify('select * from "sessions" where "id" = ? limit 1')['sql_kept'])->toBeTrue()
        ->and(classify("select * from sessions where id = 'abc'")['sql_kept'])->toBeFalse()
        ->and(classify('select * from sessions where id = $$abc$$', 'pgsql')['sql_kept'])->toBeFalse()
        ->and(classify('select * from sessions where id = "abc"', 'mysql')['sql_kept'])->toBeFalse()
        ->and(classify('select * from sessions /* abc */')['sql_kept'])->toBeFalse();
});

it('follows the framework\'s own configuration, in union with the defaults', function () {
    config([
        'session.table' => 'web_sessions',
        'cache.stores.second' => ['driver' => 'database', 'table' => 'cache_two', 'lock_table' => 'locks_two'],
        'queue.connections.second' => ['driver' => 'database', 'table' => 'jobs_two'],
    ]);
    $this->app->forgetInstance(CredentialTables::class);

    foreach (['web_sessions', 'cache_two', 'locks_two', 'jobs_two', 'sessions'] as $table) {
        expect(classify("select * from {$table}"))->toMatchArray(['withheld' => 'credentials', 'table' => $table]);
    }
});

it('withholds an application\'s tables as its own rule, never as a framework one', function () {
    config(['wireprobe.withheld_tables' => ['api_keys', 'not a table', 'sessions']]);
    $this->app->forgetInstance(CredentialTables::class);

    expect(classify('select * from api_keys join owners on owners.id = api_keys.owner_id'))->toMatchArray(['withheld' => 'app_rule', 'table' => 'api_keys'])
        ->and(classify('select * from "app_api_keys"', prefix: 'app_'))->toMatchArray(['withheld' => 'app_rule'])
        ->and(classify('select * from sessions'))->toMatchArray(['withheld' => 'credentials'])
        ->and(app(CredentialTables::class)->invalid())->toBe(['not a table']);
});

it('leaves a table that merely has a column named token alone', function () {
    expect(classify('select "token" from "posts" where "id" = ?'))->toBeNull()
        ->and(classify('select * from "users" where "email" = ?'))->toBeNull();
});

it('withholds an auth-table statement that names a credential column, whole', function (string $sql, string $column) {
    expect(classify($sql))->toMatchArray(['withheld' => 'credentials', 'table' => 'users', 'column' => $column]);
})->with([
    'remember token write' => ['update "users" set "remember_token" = ? where "id" = ?', 'remember_token'],
    'registration insert' => ['insert into "users" ("name", "email", "password") values (?, ?, ?)', 'password'],
]);
