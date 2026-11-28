<?php

namespace App\Support;

use App\Enums\Currency;

/**
 * Resultado del cálculo de un precio en una moneda.
 */
final readonly class Price
{
    public function __construct(
        public Currency $currency,
        public float $original,
        public float $final,
        public int $discount,          // porcentaje aplicado (0 = sin promoción)
        public ?string $promotion,     // nombre de la promoción aplicada
        public int $months,
    ) {}

    public function hasDiscount(): bool
    {
        return $this->discount > 0;
    }

    public function isFree(): bool
    {
        return $this->final <= 0;
    }

    public function savings(): float
    {
        return $this->original - $this->final;
    }

    public function perMonth(): float
    {
        return $this->currency->round($this->final / max(1, $this->months));
    }

    public function formatted(): string
    {
        return $this->isFree() ? 'Gratis' : $this->currency->format($this->final);
    }

    public function formattedOriginal(): string
    {
        return $this->currency->format($this->original);
    }

    /**
     * Precio "desde" de una tarjeta: por mes si el servicio vende planes mensuales,
     * si no el precio completo con su periodo ("/año", "/3 meses").
     *
     * @return array{amount: string, period: string}
     */
    public function startingFrom(bool $perMonth): array
    {
        if ($this->isFree()) {
            return ['amount' => 'Gratis', 'period' => ''];
        }

        if ($perMonth || $this->months <= 1) {
            return ['amount' => $this->formattedPerMonth(), 'period' => '/mes'];
        }

        return ['amount' => $this->currency->format($this->final), 'period' => '/'.$this->periodLabel()];
    }

    public function periodLabel(): string
    {
        return match (true) {
            $this->months <= 1 => 'mes',
            $this->months === 12 => 'año',
            $this->months % 12 === 0 => ($this->months / 12).' años',
            default => $this->months.' meses',
        };
    }

    public function formattedPerMonth(): string
    {
        return $this->currency->format($this->perMonth());
    }
}
