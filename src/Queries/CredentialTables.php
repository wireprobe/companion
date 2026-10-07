<?php

namespace Wireprobe\Companion\Queries;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Notifications\DatabaseNotification;
use Throwable;

/**
 * The closed set of framework credential tables (decision 16), pinned from the
 * framework source on Laravel 10–13 (M6.2 unit 1, pin 4), in union with the
 * names the framework's own configuration gives them — a misread config value
 * can add a table, never remove one — plus the tables the application names in
 * `withheld_tables`, which stay a separate set so a row says who decided.
 *
 * Computed once per process: these are configuration facts, not request state.
 */
class CredentialTables
{
    /** The pinned defaults. Asserted equal in a test, so it cannot grow or shrink unreviewed. */
    public const DEFAULTS = [
        'sessions',
        'cache',
        'cache_locks',
        'jobs',
        'failed_jobs',
        'job_batches',
        'password_reset_tokens',
        'notifications',
        'personal_access_tokens',
        'oauth_access_tokens',
        'oauth_refresh_tokens',
        'oauth_auth_codes',
        'oauth_clients',
        'oauth_personal_access_clients',
        'oauth_device_codes',
    ];

    private const IDENTIFIER = '/^[A-Za-z_][A-Za-z0-9_$]*(\.[A-Za-z_][A-Za-z0-9_$]*)?$/';

    /** @var array<string, true>|null lower-cased */
    private ?array $framework = null;

    /** @var array<string, true>|null lower-cased */
    private ?array $application = null;

    /** @var list<string> withheld_tables entries that are not identifiers */
    private array $invalid = [];

    /** @var list<array{table: string, columns: list<string>}>|null */
    private ?array $authColumns = null;

    public function __construct(private readonly Application $app) {}

    /** @return array<string, true> */
    public function framework(): array
    {
        if ($this->framework !== null) {
            return $this->framework;
        }

        $config = $this->app->make('config');
        $names = self::DEFAULTS;

        $names[] = $config->get('session.table');
        foreach ((array) $config->get('cache.stores', []) as $store) {
            if (is_array($store) && ($store['driver'] ?? null) === 'database') {
                $names[] = $store['table'] ?? 'cache';
                $names[] = $store['lock_table'] ?? 'cache_locks';
            }
        }
        foreach ((array) $config->get('queue.connections', []) as $connection) {
            if (is_array($connection) && ($connection['driver'] ?? null) === 'database') {
                $names[] = $connection['table'] ?? 'jobs';
            }
        }
        $names[] = $config->get('queue.failed.table');
        $names[] = $config->get('queue.batching.table');
        foreach ((array) $config->get('auth.passwords', []) as $broker) {
            if (is_array($broker)) {
                $names[] = $broker['table'] ?? null;
            }
        }
        foreach ($this->modelTables() as $table) {
            $names[] = $table;
        }

        return $this->framework = $this->set($names);
    }

    /** @return array<string, true> */
    public function application(): array
    {
        if ($this->application !== null) {
            return $this->application;
        }

        $names = [];
        foreach ((array) $this->app->make('config')->get('wireprobe.withheld_tables', []) as $entry) {
            if (is_string($entry) && preg_match(self::IDENTIFIER, $entry)) {
                $names[] = $entry;
            } else {
                $this->invalid[] = is_scalar($entry) ? (string) $entry : get_debug_type($entry);
            }
        }

        return $this->application = $this->set($names);
    }

    /** @return list<string> */
    public function invalid(): array
    {
        $this->application();

        return $this->invalid;
    }

    /**
     * The auth providers' tables and the columns the framework writes secrets
     * into: the remember token and the password hash (decision 16).
     *
     * @return list<array{table: string, columns: list<string>}>
     */
    public function authColumns(): array
    {
        if ($this->authColumns !== null) {
            return $this->authColumns;
        }

        $out = [];
        foreach ((array) $this->app->make('config')->get('auth.providers', []) as $provider) {
            if (! is_array($provider)) {
                continue;
            }
            try {
                if (($provider['driver'] ?? null) === 'eloquent' && is_string($model = $provider['model'] ?? null) && class_exists($model)) {
                    $instance = new $model;
                    $columns = [
                        method_exists($instance, 'getRememberTokenName') ? $instance->getRememberTokenName() : 'remember_token',
                        // getAuthPasswordName() arrived in Laravel 11; on 10 the column is `password`.
                        method_exists($instance, 'getAuthPasswordName') ? $instance->getAuthPasswordName() : 'password',
                    ];
                    $table = method_exists($instance, 'getTable') ? $instance->getTable() : null;
                } elseif (($provider['driver'] ?? null) === 'database') {
                    $table = $provider['table'] ?? null;
                    $columns = ['remember_token', 'password'];
                } else {
                    continue;
                }
            } catch (Throwable) {
                continue;
            }

            $columns = array_values(array_filter(array_map(fn ($c) => is_string($c) ? strtolower($c) : '', $columns)));
            if (is_string($table) && $table !== '' && $columns !== []) {
                $out[] = ['table' => strtolower($this->last($table)), 'columns' => $columns];
            }
        }

        return $this->authColumns = $out;
    }

    /** @return list<string> */
    private function modelTables(): array
    {
        $models = [DatabaseNotification::class];

        if (class_exists($sanctum = 'Laravel\Sanctum\Sanctum') && is_string($model = $sanctum::$personalAccessTokenModel ?? null)) {
            $models[] = $model;
        }
        if (class_exists($passport = 'Laravel\Passport\Passport')) {
            foreach (['tokenModel', 'refreshTokenModel', 'authCodeModel', 'clientModel', 'personalAccessClientModel', 'deviceCodeModel'] as $method) {
                try {
                    if (method_exists($passport, $method) && is_string($model = $passport::$method())) { // @phpstan-ignore function.alreadyNarrowedType, function.impossibleType
                        $models[] = $model;
                    }
                } catch (Throwable) {
                }
            }
        }

        $tables = [];
        foreach ($models as $model) {
            try {
                if (class_exists($model) && method_exists($model, 'getTable')) {
                    $tables[] = (new $model)->getTable();
                }
            } catch (Throwable) {
            }
        }

        return $tables;
    }

    /**
     * @param  list<mixed>  $names
     * @return array<string, true>
     */
    private function set(array $names): array
    {
        $set = [];
        foreach ($names as $name) {
            if (is_string($name) && $name !== '') {
                $set[strtolower($this->last($name))] = true;
            }
        }

        return $set;
    }

    private function last(string $name): string
    {
        $dot = strrpos($name, '.');

        return $dot === false ? $name : substr($name, $dot + 1);
    }
}
