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
     * Un plan por cada nombre distinto (Estándar, Premium...), para listarlos en la tarjeta:
     * el disponible de menor duración, o el primero si todos los de ese nombre están agotados.
     *
     * @return Collection<int, Plan>
     */
    public function planTiers(): Collection
    {
        return $this->plans->toBase()
            ->groupBy('name')
            ->map(fn (Collection $plans) => $plans->where('is_available', true)->sortBy('duration_months')->first() ?? $plans->first())
            ->values();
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
