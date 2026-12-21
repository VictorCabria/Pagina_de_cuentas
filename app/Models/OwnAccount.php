<?php

namespace App\Models;

use Database\Factories\OwnAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cuenta propia de la que salen los perfiles que se venden. Los perfiles de clientes
 * se cuentan aparte (ver ProfileOccupancy); profiles_reserved son los ocupados por fuera.
 */
#[Fillable([
    'service_id', 'supplier_id', 'account_email', 'account_password',
    'profiles_total', 'profiles_reserved', 'expires_on', 'notes',
])]
class OwnAccount extends Model
{
    /** @use HasFactory<OwnAccountFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'account_password' => 'encrypted',
            'profiles_total' => 'integer',
            'profiles_reserved' => 'integer',
            'expires_on' => 'date',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_on?->lt(today()) ?? false;
    }
}
