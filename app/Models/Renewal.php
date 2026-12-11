<?php

namespace App\Models;

use App\Enums\Currency;
use Database\Factories\RenewalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pago de un cliente por extender su cuenta: "Netflix de Laura, 1 mes, $15.000".
 */
#[Fillable([
    'subscription_id', 'service_id', 'customer_name', 'customer_phone',
    'months', 'amount', 'currency', 'paid_on', 'expires_on',
])]
class Renewal extends Model
{
    /** @use HasFactory<RenewalFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'months' => 'integer',
            'amount' => 'decimal:2',
            'currency' => Currency::class,
            'paid_on' => 'date',
            'expires_on' => 'date',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function serviceName(): string
    {
        return $this->service?->name ?? 'Cuenta borrada';
    }

    public function durationLabel(): string
    {
        return (new Plan(['duration_months' => $this->months]))->durationLabel();
    }

    public function formattedAmount(): string
    {
        return $this->currency->format((float) $this->amount);
    }
}
