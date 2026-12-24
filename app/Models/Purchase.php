<?php

namespace App\Models;

use App\Enums\Currency;
use Carbon\CarbonInterface;
use Database\Factories\PurchaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cuenta comprada a un proveedor (la inversión). Ej.: "Netflix 4 pantallas, US$12".
 */
#[Fillable(['service_id', 'description', 'amount', 'currency', 'purchased_on', 'duration_months', 'expires_on', 'renewal_price', 'renewed_from_id', 'renews_from', 'notes'])]
class Purchase extends Model
{
    /** @use HasFactory<PurchaseFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'currency' => Currency::class,
            'purchased_on' => 'date',
            'duration_months' => 'integer',
            'expires_on' => 'date',
            'renewal_price' => 'decimal:2',
            'renews_from' => 'date',
        ];
    }

    /**
     * Fecha de compra + meses, sin pasarse de mes: 20 nov + 6 = 20 may; 31 ene + 1 = 28 feb.
     * Una renovación pagada antes de vencer cuenta desde el vencimiento anterior ($renewsFrom).
     */
    public static function expiryFor(CarbonInterface $purchasedOn, ?int $months, ?CarbonInterface $renewsFrom = null): ?CarbonInterface
    {
        $from = $renewsFrom?->gt($purchasedOn) ? $renewsFrom : $purchasedOn;

        return $months ? $from->copy()->addMonthsNoOverflow($months) : null;
    }

    /**
     * Anota la renovación como una compra nueva (precio por mes × meses), para que
     * cuente como inversión en el mes en que se pagó.
     */
    public function renew(int $months, float $pricePerMonth, CarbonInterface $paidOn): self
    {
        return self::create([
            'service_id' => $this->service_id,
            'description' => $this->description,
            'amount' => round($pricePerMonth * $months, 2),
            'currency' => $this->currency,
            'purchased_on' => $paidOn,
            'duration_months' => $months,
            'expires_on' => self::expiryFor($paidOn, $months, $this->expires_on),
            'renewal_price' => $pricePerMonth,
            'renewed_from_id' => $this->id,
            'renews_from' => $this->expires_on,
            'notes' => $this->notes,
        ]);
    }

    /** La compra con la que se renovó esta, si ya se renovó. */
    public function renewal(): HasOne
    {
        return $this->hasOne(self::class, 'renewed_from_id');
    }

    /**
     * Agrupa las compras por cuenta: cada grupo es la compra original y sus renovaciones, en orden.
     *
     * @param  Collection<int, self>  $purchases
     * @return Collection<int, Collection<int, self>>
     */
    public static function groupByAccount(Collection $purchases): Collection
    {
        $renewals = $purchases->whereNotNull('renewed_from_id')->keyBy('renewed_from_id');

        return $purchases->whereNull('renewed_from_id')->values()->toBase()->map(function (self $purchase) use ($renewals): Collection {
            $payments = collect([$purchase]);

            while ($purchase = $renewals->get($purchase->id)) {
                $payments->push($purchase);
            }

            return $payments;
        });
    }

    /** Elimina este pago y une su renovación con el anterior, para que la cuenta no se parta en dos. */
    public function deleteFromAccount(): void
    {
        DB::transaction(function (): void {
            $renewal = $this->renewal()->first();
            $this->delete();
            $renewal?->update(['renewed_from_id' => $this->renewed_from_id]);
        });
    }

    public function isRenewal(): bool
    {
        return $this->renews_from !== null;
    }

    /** Días que faltan para que venza (negativo si ya venció); null si no vence. */
    public function daysLeft(): ?int
    {
        return $this->expires_on ? (int) today()->diffInDays($this->expires_on, false) : null;
    }

    public function durationLabel(): ?string
    {
        return match (true) {
            ! $this->duration_months => null,
            $this->duration_months === 1 => '1 mes',
            $this->duration_months === 12 => '1 año',
            default => $this->duration_months.' meses',
        };
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** Plataforma comprada, o la descripción si es otro gasto. */
    public function label(): string
    {
        return $this->service?->name ?? $this->description ?? 'Otro gasto';
    }

    public function formattedAmount(): string
    {
        return $this->currency->format((float) $this->amount);
    }
}
