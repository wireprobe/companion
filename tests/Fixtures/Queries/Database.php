<?php

namespace Wireprobe\Companion\Tests\Fixtures\Queries;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The fixture schema, created on every application boot (an in-memory SQLite database). */
class Database
{
    public static function create(): void
    {
        Schema::create('ships', function (Blueprint $t) {
            $t->id();
            $t->string('name');
        });
        Schema::create('crews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ship_id');
            $t->string('name');
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->string('value');
        });
        Schema::create('api_keys', function (Blueprint $t) {
            $t->id();
            $t->string('owner');
            $t->string('secret');
        });
        Schema::create('posts', function (Blueprint $t) {
            $t->id();
            $t->string('token');
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email');
            $t->string('password');
            $t->rememberToken();
        });
        foreach (['sessions', 'web_sessions'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->string('id')->primary();
                $t->foreignId('user_id')->nullable();
                $t->string('ip_address', 45)->nullable();
                $t->text('user_agent')->nullable();
                $t->longText('payload');
                $t->integer('last_activity');
            });
        }
        Schema::create('cache', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->mediumText('value');
            $t->integer('expiration');
        });
        Schema::create('cache_locks', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->string('owner');
            $t->integer('expiration');
        });
        Schema::create('jobs', function (Blueprint $t) {
            $t->id();
            $t->string('queue');
            $t->longText('payload');
            $t->unsignedTinyInteger('attempts');
            $t->unsignedInteger('reserved_at')->nullable();
            $t->unsignedInteger('available_at');
            $t->unsignedInteger('created_at');
        });

        foreach (['Aurora', 'Borealis', 'Corvid', 'Drift', 'Ember'] as $i => $name) {
            $id = DB::table('ships')->insertGetId(['name' => $name]);
            foreach (range(1, $i + 1) as $n) {
                DB::table('crews')->insert(['ship_id' => $id, 'name' => "{$name} crew {$n}"]);
            }
        }
        DB::table('settings')->insert([['key' => 'locale', 'value' => 'en'], ['key' => 'theme', 'value' => 'dark']]);
        DB::table('api_keys')->insert(['owner' => 'ops', 'secret' => 'sk-test']);
        DB::table('users')->insert(['name' => 'Dev', 'email' => 'dev@example.test', 'password' => 'hash']);
    }
}

/** @property string $name */
class Ship extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return HasMany<Crew, $this> */
    public function crews(): HasMany
    {
        return $this->hasMany(Crew::class);
    }
}

class Crew extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}

class User extends Authenticatable
{
    public $timestamps = false;

    protected $guarded = [];
}
