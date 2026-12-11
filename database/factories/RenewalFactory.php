<?php

namespace Database\Factories;

use App\Enums\Currency;
use App\Models\Renewal;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Renewal>
 */
class RenewalFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'months' => 1,
            'amount' => 15000,
            'currency' => Currency::COP,
            'paid_on' => today(),
            'expires_on' => today()->addMonthNoOverflow(),
        ];
    }

    /** Renovación de una cuenta, con su cliente y plataforma. */
    public function forSubscription(Subscription $subscription): static
    {
        return $this->state([
            'subscription_id' => $subscription->id,
            'service_id' => $subscription->service_id,
            'customer_name' => $subscription->customer_name,
            'customer_phone' => $subscription->customer_phone,
        ]);
    }
}
