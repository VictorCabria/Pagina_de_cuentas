<?php

namespace Database\Factories;

use App\Models\OwnAccount;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OwnAccount>
 */
class OwnAccountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service_id' => fn () => Service::create(['name' => 'Servicio '.fake()->unique()->word()])->id,
            'account_email' => fake()->unique()->safeEmail(),
            'account_password' => 'clave-'.fake()->numerify('####'),
            'profiles_total' => 5,
            'profiles_reserved' => 0,
            'expires_on' => today()->addMonth(),
        ];
    }
}
