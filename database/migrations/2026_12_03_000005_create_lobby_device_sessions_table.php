<?php

use App\Enums\TerminationReason;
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
        $allowedReasons = implode(
            ', ',
            array_map(
                static fn (TerminationReason $reason): string => "'{$reason->value}'",
                TerminationReason::cases(),
            ),
        );

        if (DB::getDriverName() === 'sqlite') {
            DB::statement(<<<SQL
                CREATE TABLE "lobby_device_sessions" (
                    "id" integer NOT NULL PRIMARY KEY AUTOINCREMENT,
                    "lobby_device_id" integer NOT NULL,
                    "user_id" integer NOT NULL,
                    "session_id" varchar NOT NULL UNIQUE,
                    "ip_address" varchar NOT NULL,
                    "user_agent" varchar NULL,
                    "started_at" datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    "last_activity_at" datetime NULL,
                    "ended_at" datetime NULL,
                    "termination_reason" varchar NULL,
                    "terminated_by" integer NULL,
                    CONSTRAINT "fk_lobby_device_sessions_lobby_device_id_lobby_devices" FOREIGN KEY ("lobby_device_id") REFERENCES "lobby_devices" ("id") ON DELETE CASCADE,
                    CONSTRAINT "fk_lobby_device_sessions_user_id_users" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON DELETE RESTRICT,
                    CONSTRAINT "fk_lobby_device_sessions_terminated_by_users" FOREIGN KEY ("terminated_by") REFERENCES "users" ("id") ON DELETE SET NULL,
                    CONSTRAINT "chk_lobby_device_sessions_termination_reason" CHECK ("termination_reason" IS NULL OR "termination_reason" IN ({$allowedReasons}))
                )
            SQL);

            DB::statement('CREATE INDEX "idx_lobby_sessions_device_ended" ON "lobby_device_sessions" ("lobby_device_id", "ended_at")');

            return;
        }

        Schema::create('lobby_device_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lobby_device_id');
            $table->unsignedBigInteger('user_id');
            $table->string('session_id', 255)->unique();
            $table->string('ip_address', 45);
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('termination_reason', 50)->nullable();
            $table->unsignedBigInteger('terminated_by')->nullable();

            $table->index(['lobby_device_id', 'ended_at'], 'idx_lobby_sessions_device_ended');

            $table->foreign('lobby_device_id', 'fk_lobby_device_sessions_lobby_device_id_lobby_devices')->references('id')->on('lobby_devices')->cascadeOnDelete();
            $table->foreign('user_id', 'fk_lobby_device_sessions_user_id_users')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('terminated_by', 'fk_lobby_device_sessions_terminated_by_users')->references('id')->on('users')->nullOnDelete();
        });

        DB::statement("ALTER TABLE lobby_device_sessions ADD CONSTRAINT chk_lobby_device_sessions_termination_reason CHECK (termination_reason IS NULL OR termination_reason IN ({$allowedReasons}))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lobby_device_sessions');
    }
};
