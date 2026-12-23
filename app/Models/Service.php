<?php

namespace App\Models;

use App\Enums\Currency;
use App\Models\Concerns\HasSlug;
use App\Support\Price;
use App\Support\UploadedImage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Plataforma que se vende (Netflix, Spotify, ChatGPT...).
 */
#[Fillable([
    'category_id', 'name', 'slug', 'tagline', 'description', 'logo', 'color', 'features',
    'is_available', 'is_active', 'is_featured', 'sort_order',
])]
class Service extends Model
{
    use HasSlug;

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'is_available' => 'boolean',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function plans(): HasMany
    {
        return $this->hasMany(Plan::class)->chaperone()->orderBy('sort_order')->orderBy('duration_months');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }

    /** Se puede comprar: el servicio tiene cupos y al menos un plan disponible. */
    public function inStock(): bool
    {
        return $this->is_available && $this->plans->contains('is_available', true);
    }

    /**
     * Plan disponible para mostrar "desde ...": el plan de 1 mes más barato si se vende por meses
     * (su precio real, no un promedio de planes largos); si no, el más barato con su periodo ("/año").
     */
    public function cheapestPrice(Currency $currency): ?Price
    {
        return $this->plans
            ->where('is_available', true)
            ->when($this->sellsMonthly(), fn ($plans) => $plans->where('duration_months', 1))
            ->map(fn (Plan $plan) => $plan->price($currency))
            ->sortBy(fn (Price $price) => $price->final)
            ->first();
    }

    /** Tiene un plan de 1 mes disponible: tiene sentido mostrar el precio "/mes". */
    public function sellsMonthly(): bool
    {
        return $this->plans->contains(fn (Plan $plan) => $plan->is_available && $plan->duration_months === 1);
    }

    /**
     * Un plan por cada tipo (Básico, Estándar, Premium) para listarlos en la tarjeta: el disponible
     * de menor duración, o el primero si todos los de ese tipo están agotados.
     * Vacío si no hay ninguno disponible con tipo: la tarjeta muestra el "desde ..." normal.
     *
     * @return Collection<int, Plan>
     */
    public function planTiers(): Collection
    {
        $plans = $this->plans->toBase()->whereNotNull('tier');

        if (! $plans->contains('is_available', true)) {
            return collect();
        }

        return $plans
            ->groupBy(fn (Plan $plan) => $plan->tier->value)
            ->map(fn (Collection $plans) => $plans->where('is_available', true)->sortBy('duration_months')->first() ?? $plans->first())
            ->sortBy(fn (Plan $plan) => $plan->tier->rank())
            ->values();
    }

    /**
     * Planes con tipo, agrupados de Básico a Premium y cada grupo de menor a mayor duración,
     * para elegir primero el tipo y luego el tiempo en la página del servicio.
     *
     * @return Collection<string, Collection<int, Plan>>
     */
    public function plansByTier(): Collection
    {
        return $this->plans->toBase()
            ->whereNotNull('tier')
            ->sortBy([
                fn (Plan $a, Plan $b) => $a->tier->rank() <=> $b->tier->rank(),
                fn (Plan $a, Plan $b) => $a->duration_months <=> $b->duration_months,
            ])
            ->groupBy(fn (Plan $plan) => $plan->tier->value);
    }

    /**
     * Filas de la tabla de precios de la tarjeta: un plan por tipo o, si no usa tipos,
     * sus planes de menor a mayor duración.
     *
     * @return Collection<int, Plan>
     */
    public function priceRows(): Collection
    {
        $tiers = $this->planTiers();

        if ($tiers->isNotEmpty()) {
            return $tiers;
        }

        $plans = $this->plans->toBase();
        $untiered = $plans->whereNull('tier');

        return ($untiered->isNotEmpty() ? $untiered : $plans)->sortBy('duration_months')->values();
    }

    /** Porcentaje que se ahorra por mes frente al plan de 1 mes del mismo tipo y nombre (0 si no hay con qué comparar). */
    public function savingsPercent(Plan $plan, Currency $currency): int
    {
        $monthly = $this->plans->first(fn (Plan $other) => $other->is_available
            && $other->duration_months === 1
            && $other->tier === $plan->tier
            && $other->name === $plan->name);

        if ($monthly === null || $plan->duration_months === 1 || $monthly->price($currency)->isFree()) {
            return 0;
        }

        return max(0, (int) round(100 * (1 - $plan->price($currency)->perMonth() / $monthly->price($currency)->final)));
    }

    /** Mayor descuento vigente entre sus planes (0 si no hay promoción). */
    public function bestDiscount(Currency $currency): int
    {
        return (int) $this->plans->map(fn (Plan $plan) => $plan->price($currency)->discount)->max();
    }

    public function logoUrl(): ?string
    {
        if (blank($this->logo)) {
            return null;
        }

        return match (true) {
            UploadedImage::isLink($this->logo) => UploadedImage::bundledPath($this->logo) ?? $this->logo,
            str_starts_with($this->logo, 'images/') => '/'.$this->logo,
            default => Storage::disk('public')->url($this->logo),
        };
    }

    /** Inicial para mostrar cuando no hay logo. */
    public function initials(): string
    {
        return mb_strtoupper(mb_substr($this->name, 0, 1));
    }
}
