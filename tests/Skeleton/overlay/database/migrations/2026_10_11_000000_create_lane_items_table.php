<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lane_items', function (Blueprint $t) {
            $t->id();
            $t->string('name');
        });
        DB::table('lane_items')->insert([['name' => 'first'], ['name' => 'second'], ['name' => 'third']]);
    }
};
