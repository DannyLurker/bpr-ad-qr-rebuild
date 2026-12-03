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
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->unsignedBigInteger('actor_role_id')->nullable();
            $table->unsignedBigInteger('lobby_device_id')->nullable();
            $table->string('action', 100);
            $table->string('target_type', 100)->nullable();
            $table->string('target_id', 100)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['actor_user_id', 'created_at'], 'idx_activity_logs_actor_created');
            $table->index(['action', 'created_at'], 'idx_activity_logs_action_created');
            $table->index(['target_type', 'target_id'], 'idx_activity_logs_target');

            $table->foreign('actor_user_id', 'fk_activity_logs_actor_user_id_users')->references('id')->on('users')->nullOnDelete();
            $table->foreign('actor_role_id', 'fk_activity_logs_actor_role_id_roles')->references('id')->on('roles')->nullOnDelete();
            $table->foreign('lobby_device_id', 'fk_activity_logs_lobby_device_id_lobby_devices')->references('id')->on('lobby_devices')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
