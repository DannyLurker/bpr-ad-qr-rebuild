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
        Schema::table('activity_logs', function (Blueprint $table): void {
            $table->index('created_at', 'idx_activity_logs_created_at');
            $table->index('ip_address', 'idx_activity_logs_ip_address');
        });

        Schema::table('transaction_logs', function (Blueprint $table): void {
            $table->index('transaction_date', 'idx_tx_logs_transaction_date');
            $table->index('created_at', 'idx_tx_logs_created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table): void {
            $table->dropIndex('idx_activity_logs_created_at');
            $table->dropIndex('idx_activity_logs_ip_address');
        });

        Schema::table('transaction_logs', function (Blueprint $table): void {
            $table->dropIndex('idx_tx_logs_transaction_date');
            $table->dropIndex('idx_tx_logs_created_at');
        });
    }
};
