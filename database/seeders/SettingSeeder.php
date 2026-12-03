<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    /**
     * Seed the singleton settings row without overwriting operator changes.
     */
    public function run(): void
    {
        Setting::current();
    }
}
