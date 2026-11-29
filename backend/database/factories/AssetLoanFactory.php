<?php

namespace Database\Factories;

use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class AssetLoanFactory extends Factory
{
    protected $model = AssetLoan::class;

    public function definition(): array
    {
        $borrowedAt = now();

        return [
            'asset_id' => Asset::factory()->state(['status' => 'dipinjam']),
            'recorded_by_user_id' => User::factory(),
            'borrower_name' => fake()->name(),
            'borrower_nim' => '23/'.fake()->unique()->numerify('######').'/SV/'.fake()->numerify('#####'),
            'purpose' => 'Praktikum Laboratorium TRPL',
            'borrowed_at' => $borrowedAt,
            'due_at' => $borrowedAt->copy()->addDays(2),
            'returned_at' => null,
            'return_note' => null,
        ];
    }
}
