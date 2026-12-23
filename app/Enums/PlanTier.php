<?php

namespace App\Enums;

/**
 * Tipo de plan, de menor a mayor. Los planes sin tipo se venden solo por meses.
 */
enum PlanTier: string
{
    case Basic = 'basic';
    case Standard = 'standard';
    case Premium = 'premium';

    public function label(): string
    {
        return match ($this) {
            self::Basic => 'Básico',
            self::Standard => 'Estándar',
            self::Premium => 'Premium',
        };
    }

    /** Posición en la tarjeta de la tienda. */
    public function rank(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
