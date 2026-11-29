<?php

namespace Tests\Unit;

use App\Support\BusinessHours;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BusinessHoursTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string, bool}>
     */
    public static function moments(): array
    {
        return [
            'antes de abrir' => ['08:00', '23:00', '07:59', false],
            'al abrir' => ['08:00', '23:00', '08:00', true],
            'a mitad del día' => ['08:00', '23:00', '15:30', true],
            'justo antes de cerrar' => ['08:00', '23:00', '22:59', true],
            'al cerrar' => ['08:00', '23:00', '23:00', false],
            'pasada la medianoche, horario nocturno' => ['18:00', '02:00', '01:00', true],
            'mañana, horario nocturno' => ['18:00', '02:00', '10:00', false],
        ];
    }

    #[DataProvider('moments')]
    public function test_knows_if_the_store_is_open(string $opensAt, string $closesAt, string $bogotaTime, bool $expected): void
    {
        $at = CarbonImmutable::parse("2026-11-30 {$bogotaTime}", BusinessHours::TIMEZONE);

        $this->assertSame($expected, (new BusinessHours($opensAt, $closesAt))->isOpen($at));
    }

    public function test_uses_colombia_time_even_when_the_clock_is_in_utc(): void
    {
        // 02:00 UTC = 9:00 p. m. del día anterior en Colombia.
        $this->assertTrue((new BusinessHours('08:00', '23:00'))->isOpen(CarbonImmutable::parse('2026-12-01 02:00', 'UTC')));
    }

    public function test_label_uses_12_hour_format(): void
    {
        $this->assertSame('8:00 a. m. a 11:00 p. m.', (new BusinessHours('08:00', '23:00'))->label());
        $this->assertSame('12:00 p. m. a 12:30 a. m.', (new BusinessHours('12:00', '00:30'))->label());
    }
}
