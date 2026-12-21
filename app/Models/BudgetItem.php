<?php

namespace App\Models;

use App\Enums\Currency;
use Database\Factories\BudgetItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Compra que se piensa hacer. Solo es un estimado: Finanzas e Inversión no la cuentan.
 */
#[Fillable(['service_id', 'supplier_id', 'description', 'quantity', 'unit_amount', 'currency', 'planned_on', 'notes'])]
class BudgetItem extends Model
{
    /** @use HasFactory<BudgetItemFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_amount' => 'decimal:2',
            'currency' => Currency::class,
            'planned_on' => 'date',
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

    /** Plataforma que se piensa comprar, o la descripción si es otro gasto. */
    public function label(): string
    {
        return $this->service?->name ?? $this->description ?? 'Otro gasto';
    }

    public function total(): float
    {
        return $this->quantity * (float) $this->unit_amount;
    }
}
