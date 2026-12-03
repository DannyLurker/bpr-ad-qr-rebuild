<?php

namespace Database\Factories;

use App\Enums\TransactionType;
use App\Models\LobbyDevice;
use App\Models\TransactionLog;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TransactionLog>
 */
class TransactionLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'idempotency_key' => (string) Str::uuid(),
            'lobby_device_id' => LobbyDevice::factory(),
            'lobby_session_id' => null,
            'account_owner_name' => fake()->name(),
            'initiator_phone_number' => fake()->numerify('08##########'),
            'cif' => fake()->numerify('00####'),
            'transaction_type' => TransactionType::Deposit,
            'transaction_date' => now()->toDateString(),
            'account_number' => fake()->numerify('0101########'),
            'account_type' => 'Tabungan',
            'source_of_funds' => 'Gaji',
            'amount' => '500000.00',
            'remarks' => null,
            'created_at' => now(),
        ];
    }

    /**
     * Configure the transaction log as a withdrawal slip.
     */
    public function withdrawal(): static
    {
        return $this->state(fn (array $attributes): array => [
            'transaction_type' => TransactionType::Withdrawal,
            'source_of_funds' => null,
        ]);
    }
}
