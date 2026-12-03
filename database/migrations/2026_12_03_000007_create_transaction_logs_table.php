<?php

use App\Enums\TransactionType;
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
        $allowedTypes = implode(
            ', ',
            array_map(
                static fn (TransactionType $type): string => "'{$type->value}'",
                TransactionType::cases(),
            ),
        );

        if (DB::getDriverName() === 'sqlite') {
            DB::statement(<<<SQL
                CREATE TABLE "transaction_logs" (
                    "id" integer NOT NULL PRIMARY KEY AUTOINCREMENT,
                    "idempotency_key" varchar NOT NULL UNIQUE,
                    "lobby_device_id" integer NOT NULL,
                    "lobby_session_id" integer NULL,
                    "account_owner_name" varchar NULL,
                    "initiator_phone_number" varchar NULL,
                    "cif" varchar NOT NULL,
                    "transaction_type" varchar NOT NULL,
                    "transaction_date" date NOT NULL,
                    "account_number" varchar NOT NULL,
                    "account_type" varchar NOT NULL,
                    "source_of_funds" varchar NULL,
                    "amount" numeric NOT NULL,
                    "remarks" varchar NULL,
                    "created_at" datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    CONSTRAINT "fk_transaction_logs_lobby_device_id_lobby_devices" FOREIGN KEY ("lobby_device_id") REFERENCES "lobby_devices" ("id") ON DELETE RESTRICT,
                    CONSTRAINT "fk_transaction_logs_lobby_session_id_lobby_device_sessions" FOREIGN KEY ("lobby_session_id") REFERENCES "lobby_device_sessions" ("id") ON DELETE SET NULL,
                    CONSTRAINT "chk_transaction_logs_transaction_type" CHECK ("transaction_type" IN ({$allowedTypes})),
                    CONSTRAINT "chk_transaction_logs_amount" CHECK ("amount" > 0)
                )
            SQL);

            DB::statement('CREATE INDEX "idx_tx_logs_cif_date" ON "transaction_logs" ("cif", "transaction_date")');
            DB::statement('CREATE INDEX "idx_tx_logs_device_date" ON "transaction_logs" ("lobby_device_id", "transaction_date")');

            return;
        }

        Schema::create('transaction_logs', function (Blueprint $table) {
            $table->id();
            $table->string('idempotency_key', 64)->unique();
            $table->unsignedBigInteger('lobby_device_id');
            $table->unsignedBigInteger('lobby_session_id')->nullable();
            $table->string('account_owner_name', 150)->nullable();
            $table->string('initiator_phone_number', 50)->nullable();
            $table->string('cif', 50);
            $table->string('transaction_type', 30);
            $table->date('transaction_date');
            $table->string('account_number', 50);
            $table->string('account_type', 100);
            $table->string('source_of_funds', 150)->nullable();
            $table->decimal('amount', 18, 2);
            $table->string('remarks', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['cif', 'transaction_date'], 'idx_tx_logs_cif_date');
            $table->index(['lobby_device_id', 'transaction_date'], 'idx_tx_logs_device_date');

            $table->foreign('lobby_device_id', 'fk_transaction_logs_lobby_device_id_lobby_devices')->references('id')->on('lobby_devices')->restrictOnDelete();
            $table->foreign('lobby_session_id', 'fk_transaction_logs_lobby_session_id_lobby_device_sessions')->references('id')->on('lobby_device_sessions')->nullOnDelete();
        });

        DB::statement("ALTER TABLE transaction_logs ADD CONSTRAINT chk_transaction_logs_transaction_type CHECK (transaction_type IN ({$allowedTypes}))");
        DB::statement('ALTER TABLE transaction_logs ADD CONSTRAINT chk_transaction_logs_amount CHECK (amount > 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transaction_logs');
    }
};
