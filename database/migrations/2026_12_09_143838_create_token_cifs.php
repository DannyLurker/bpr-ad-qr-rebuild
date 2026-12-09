<?php

use App\Models\User;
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
        Schema::create("token_cifs", function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();
            $table->string('customer_cif')->unique();
            $table->foreignIdFor(User::class, 'created_by');
            $table->timestamp('created_at')->useCurrent()->index();;
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::drop('token_cifs');
    }
};
