<?php

namespace Database\Factories;

use App\Enums\Currency;
use App\Models\BudgetItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BudgetItem>
 */
class BudgetItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'description' => 'Cuenta '.fake()->numberBetween(1, 99),
            'quantity' => 1,
            'unit_amount' => 20000,
            'currency' => Currency::COP,
        ];
    }
}
