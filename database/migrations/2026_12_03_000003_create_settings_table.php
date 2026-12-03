<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement(<<<'SQL'
                CREATE TABLE "settings" (
                    "id" integer NOT NULL DEFAULT 1 PRIMARY KEY,
                    "max_lobby_devices" integer NOT NULL DEFAULT 1,
                    "kiosk_idle_timeout_seconds" integer NOT NULL DEFAULT 120,
                    "pin_max_failed_attempts" integer NOT NULL DEFAULT 3,
                    "pin_lockout_minutes" integer NOT NULL DEFAULT 15,
                    "updated_by" integer NULL,
                    "updated_at" datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    CONSTRAINT "fk_settings_updated_by_users" FOREIGN KEY ("updated_by") REFERENCES "users" ("id") ON DELETE SET NULL,
                    CONSTRAINT "chk_settings_singleton_id" CHECK ("id" = 1)
                )
            SQL);

            return;
        }

        Schema::create('settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->default(1)->primary();
            $table->unsignedInteger('max_lobby_devices')->default(1);
            $table->unsignedInteger('kiosk_idle_timeout_seconds')->default(120);
            $table->unsignedTinyInteger('pin_max_failed_attempts')->default(3);
            $table->unsignedTinyInteger('pin_lockout_minutes')->default(15);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamp('updated_at')->useCurrent();

            $table->foreign('updated_by', 'fk_settings_updated_by_users')->references('id')->on('users')->nullOnDelete();
        });

        DB::statement('ALTER TABLE settings ADD CONSTRAINT chk_settings_singleton_id CHECK (id = 1)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
