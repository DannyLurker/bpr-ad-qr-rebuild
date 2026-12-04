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
        // SQLite cannot add a NOT NULL column without a default in one ALTER TABLE statement,
        // so add role_id nullable first and tighten it with the foreign key in a second step.
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id')->nullable()->after('id');
            $table->boolean('is_active')->default(true)->after('password');
            $table->boolean('must_change_password')->default(false)->after('is_active');
            $table->timestamp('password_changed_at')->nullable()->after('must_change_password');
            $table->string('last_login_ip', 45)->nullable()->after('password_changed_at');
            $table->timestamp('last_login_at')->nullable()->after('last_login_ip');
            $table->unsignedBigInteger('created_by')->nullable()->after('last_login_at');
            $table->softDeletes();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id')->nullable(false)->change();
            $table->foreign('role_id', 'fk_users_role_id_roles')->references('id')->on('roles')->restrictOnDelete();
            $table->foreign('created_by', 'fk_users_created_by_users')->references('id')->on('users')->nullOnDelete();
            $table->index(['role_id', 'is_active'], 'idx_users_role_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $isSqlite = DB::getDriverName() === 'sqlite';

        Schema::table('users', function (Blueprint $table) use ($isSqlite) {
            $table->dropForeign($isSqlite ? ['role_id'] : 'fk_users_role_id_roles');
            $table->dropForeign($isSqlite ? ['created_by'] : 'fk_users_created_by_users');
            $table->dropIndex('idx_users_role_active');
            $table->dropColumn([
                'role_id',
                'is_active',
                'must_change_password',
                'password_changed_at',
                'last_login_ip',
                'last_login_at',
                'created_by',
                'deleted_at',
            ]);
        });
    }
};
