<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Horario de atención de la tienda (hora de Colombia), con apertura y cierre en formato 24 h.
 */
class BusinessHours
{
    /** Colombia y Panamá comparten la misma hora; la app guarda todo en UTC. */
    public const TIMEZONE = 'America/Bogota';

    public function __construct(public string $opensAt, public string $closesAt) {}

    public static function fromSettings(): self
    {
        return new self(Setting::get('business_open'), Setting::get('business_close'));
    }

    /**
     * Abierto desde la apertura hasta justo antes del cierre. Si el cierre es menor
     * que la apertura (p. ej. 18:00 a 02:00), el horario cruza la medianoche.
     */
    public function isOpen(?CarbonInterface $at = null): bool
    {
        $now = ($at ?? CarbonImmutable::now())->setTimezone(self::TIMEZONE)->format('H:i');

        if ($this->opensAt === $this->closesAt) {
            return true;
        }

        return $this->opensAt < $this->closesAt
            ? $now >= $this->opensAt && $now < $this->closesAt
            : $now >= $this->opensAt || $now < $this->closesAt;
    }

    /** 08:00 y 23:00 → «8:00 a. m. a 11:00 p. m.» */
    public function label(): string
    {
        return self::format($this->opensAt).' a '.self::format($this->closesAt);
    }

    /** 08:00 → «8:00 a. m.» */
    public static function format(string $time): string
    {
        $parsed = CarbonImmutable::createFromFormat('H:i', $time);

        return $parsed->format('g:i').($parsed->hour < 12 ? ' a. m.' : ' p. m.');
    }
}
