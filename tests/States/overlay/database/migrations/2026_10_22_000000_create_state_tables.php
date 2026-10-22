<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/** The state pages' tables and their rows (M6.3 brief, decision D). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('state_ships', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('flag');
        });
        Schema::create('state_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('value');
        });
        Schema::create('state_secrets', function (Blueprint $table) {
            $table->id();
            $table->string('token');
        });

        $flags = ['teal', 'amber', 'slate'];
        foreach (range(1, 30) as $i) {
            DB::table('state_ships')->insert(['name' => "Vessel {$i}", 'flag' => $flags[$i % 3]]);
        }
        DB::table('state_settings')->insert([['key' => 'currency', 'value' => 'EUR'], ['key' => 'port', 'value' => 'Piraeus']]);
        DB::table('state_secrets')->insert(['token' => 'state-secret-token']);
        DB::table('users')->insert(['name' => 'Harbor Master', 'email' => 'master@harbor.test', 'password' => Hash::make('password'), 'remember_token' => 'remember-me-token']);
    }
};
