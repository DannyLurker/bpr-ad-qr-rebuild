<?php

namespace Database\Factories;

use App\Models\TokenCif;
use App\Models\User;
use App\Services\Qr\QrTokenCodeGenerator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TokenCif>
 */
class TokenCifFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<TokenCif>
     */
    protected $model = TokenCif::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fn (): string => (new QrTokenCodeGenerator)->generate(),
            'customer_cif' => fake()->unique()->numerify('########'),
            'created_by' => User::factory(),
            'created_at' => now(),
        ];
    }
}
