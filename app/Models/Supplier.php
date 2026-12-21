<?php

namespace App\Models;

use App\Support\Phone;
use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A quién se le compran las cuentas, con su link o su número de WhatsApp.
 */
#[Fillable(['name', 'phone', 'link', 'notes'])]
class Supplier extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use HasFactory;

    public function ownAccounts(): HasMany
    {
        return $this->hasMany(OwnAccount::class);
    }

    public function formattedPhone(): ?string
    {
        return Phone::format($this->phone);
    }

    public function whatsappUrl(): ?string
    {
        return filled($this->phone) ? 'https://wa.me/'.$this->phone : null;
    }
}
