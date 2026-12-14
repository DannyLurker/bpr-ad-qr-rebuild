<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('lobby_devices', function (Blueprint $table) {
            $table->string('printer_ip', 45)->nullable()->after('last_ip_address');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lobby_devices', function (Blueprint $table) {
            $table->dropColumn('printer_ip');
        });
    }
};
