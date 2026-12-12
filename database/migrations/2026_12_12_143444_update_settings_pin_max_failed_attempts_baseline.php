<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Move an existing singleton settings row from the historical 3 attempt
     * default to the 5 attempt baseline without touching operator chosen values.
     *
     * The settings migration keeps its historical schema default of 3; the new
     * baseline lives in the Setting model attributes, the factory, and the seeder.
     */
    public function up(): void
    {
        DB::table('settings')
            ->where('id', 1)
            ->where('pin_max_failed_attempts', 3)
            ->update(['pin_max_failed_attempts' => 5]);
    }

    /**
     * Reverse the data update for rows that still hold the new baseline.
     */
    public function down(): void
    {
        DB::table('settings')
            ->where('id', 1)
            ->where('pin_max_failed_attempts', 5)
            ->update(['pin_max_failed_attempts' => 3]);
    }
};
