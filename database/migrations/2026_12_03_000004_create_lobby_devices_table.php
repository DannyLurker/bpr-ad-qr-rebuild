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
        Schema::create('lobby_devices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('device_code', 50)->unique();
            $table->string('device_name', 150);
            $table->string('location', 150)->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('active_session_id', 255)->nullable()->unique();
            $table->string('last_ip_address', 45)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->softDeletes();

            $table->foreign('user_id', 'fk_lobby_devices_user_id_users')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('created_by', 'fk_lobby_devices_created_by_users')->references('id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lobby_devices');
    }
};
