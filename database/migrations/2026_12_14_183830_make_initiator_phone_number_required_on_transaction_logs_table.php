<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Make the initiator phone required on populated databases.
     *
     * The create migration already declares the column NOT NULL for fresh
     * installs. Databases created while the column was still nullable can
     * hold slip rows with a null or empty phone; those rows were written
     * before the required rule existed and carry no usable phone value.
     * They are removed here, together with their targeted activity rows,
     * before the NOT NULL constraint is applied. Valid rows are untouched.
     * The deletion cannot be undone by down(), which only relaxes the
     * constraint again.
     */
    public function up(): void
    {
        if (! Schema::hasTable('transaction_logs')) {
            return;
        }

        $column = collect(Schema::getColumns('transaction_logs'))
            ->firstWhere('name', 'initiator_phone_number');

        if ($column === null || $column['nullable'] === false) {
            return;
        }

        $invalidIds = DB::table('transaction_logs')
            ->whereNull('initiator_phone_number')
            ->orWhere('initiator_phone_number', '')
            ->pluck('id');

        if ($invalidIds->isNotEmpty()) {
            DB::table('activity_logs')
                ->where('target_type', 'transaction_log')
                ->whereIn('target_id', $invalidIds->map(static fn (mixed $id): string => (string) $id))
                ->delete();

            DB::table('transaction_logs')->whereIn('id', $invalidIds)->delete();
        }

        Schema::table('transaction_logs', function (Blueprint $table): void {
            $table->string('initiator_phone_number', 50)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        // Forward only: the rows removed by up() cannot be restored, and
        // relaxing the constraint again would only reopen the invalid
        // state this migration closes. Rolling back this migration alone
        // is therefore a no-op; the create migration down() still drops
        // the table on a full rollback.
    }
};
