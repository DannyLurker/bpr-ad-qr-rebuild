 <!-- #region --><?php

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
        Schema::create('customer_pins', function (Blueprint $table) {
            $table->id();
            $table->string('cif', 50)->unique();
            $table->string('pin_hash', 255)->nullable();
            $table->string('temp_pin_hash', 255)->nullable();
            $table->boolean('must_change_pin')->default(true);
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('pin_changed_at')->nullable();
            $table->unsignedBigInteger('last_reset_by')->nullable();
            $table->timestamp('last_reset_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();

            $table->foreign('last_reset_by', 'fk_customer_pins_last_reset_by_users')->references('id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_pins');
    }
};
