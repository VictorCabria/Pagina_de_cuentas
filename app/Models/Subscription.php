<?php

namespace App\Models;

use App\Enums\Currency;
use App\Support\Phone;
use App\Support\Pricing;
use Carbon\CarbonInterface;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Cuenta entregada a un cliente: plataforma, datos de acceso y vigencia.
 */
#[Fillable([
    'service_id', 'order_id', 'customer_name', 'customer_phone', 'account_email',
    'account_password', 'profile_name', 'pin', 'starts_on', 'expires_on', 'notes',
])]
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use HasFactory;

    /** Días antes del vencimiento en que se marca "Vence pronto". */
    public const EXPIRING_DAYS = 5;

    protected function casts(): array
    {
        return [
            'account_password' => 'encrypted',
            'starts_on' => 'date',
            'expires_on' => 'date',
            'expiry_alerted_for' => 'date',
            'reminder_sent_for' => 'date',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function renewals(): HasMany
    {
        return $this->hasMany(Renewal::class);
    }

    /**
     * Extiende la vigencia desde el vencimiento (o desde hoy si ya venció)
     * y deja anotado lo que pagó el cliente.
     */
    public function renew(int $months, float $amount, Currency $currency, CarbonInterface $paidOn): Renewal
    {
        $from = $this->expires_on->lt(today()) ? today() : $this->expires_on;
        $this->update(['expires_on' => $from->copy()->addMonthsNoOverflow($months)]);

        return $this->renewals()->create([
            'service_id' => $this->service_id,
            'customer_name' => $this->customer_name,
            'customer_phone' => $this->customer_phone,
            'months' => $months,
            'amount' => $amount,
            'currency' => $currency,
            'paid_on' => $paidOn,
            'expires_on' => $this->expires_on,
        ]);
    }

    /**
     * Lo que se cobró por esta cuenta en su orden: el precio del plan de su plataforma.
     * Si vino en un combo no se puede separar, y el monto queda en null.
     *
     * @return array{amount: ?float, currency: Currency, months: int, paid_on: CarbonInterface, label: string}|null
     */
    public function initialPayment(): ?array
    {
        if (! $this->order?->isPaid()) {
            return null;
        }

        $this->order->loadMissing(['items.plan', 'items.combo.plans']);
        $item = $this->order->items->first(fn (OrderItem $item) => $item->plan?->service_id === $this->service_id)
            ?? $this->order->items->first(fn (OrderItem $item) => $item->combo?->plans->contains('service_id', $this->service_id));

        if ($item === null) {
            return null;
        }

        return [
            'amount' => $item->plan_id ? (float) $item->unit_price : null,
            'currency' => $this->order->currency,
            'months' => $item->duration_months,
            'paid_on' => $this->order->paid_at ?? $this->order->created_at,
            'label' => $item->plan_id ? "{$item->plan_name} ({$item->durationLabel()})" : "En el combo {$item->plan_name}",
        ];
    }

    /**
     * Compra original y renovaciones de esta cuenta, de la más antigua a la más reciente.
     *
     * @return Collection<int, array{type: string, date: CarbonInterface, label: string, amount: ?float, currency: Currency}>
     */
    public function paymentHistory(): Collection
    {
        $initial = $this->initialPayment();

        return collect($initial ? [[...$initial, 'type' => 'order', 'date' => $initial['paid_on']]] : [])
            ->concat($this->renewals->map(fn (Renewal $renewal) => [
                'type' => 'renewal',
                'date' => $renewal->paid_on,
                'label' => 'Renovación '.$renewal->durationLabel(),
                'amount' => (float) $renewal->amount,
                'currency' => $renewal->currency,
            ]))
            ->sortBy(fn (array $payment) => $payment['date']->timestamp)
            ->values();
    }

    /**
     * Precios con los que se cobra una renovación, sacados de los planes de la plataforma
     * (los que se ponen en Servicios), en la moneda de su orden o la de los ajustes.
     * Si la cuenta vino de un plan, se usan los planes del mismo tipo ("Perfil", "Cuenta completa").
     * Sin planes, se usa lo último que pagó (renovación u orden). Null si no hay de dónde sacarlo.
     *
     * @return array{currency: Currency, per_month: float, by_duration: array<int, float>}|null
     */
    public function renewalPricing(): ?array
    {
        $currency = $this->order?->currency ?? Currency::from(Setting::get('default_currency'));
        $plans = $this->service->plans;

        $orderedPlan = $this->order?->items
            ->first(fn (OrderItem $item) => $item->plan?->service_id === $this->service_id)
            ?->plan;
        if ($orderedPlan !== null) {
            $sameKind = $plans->filter(fn (Plan $plan) => $plan->name === $orderedPlan->name && $plan->tier === $orderedPlan->tier);
            $plans = $sameKind->isNotEmpty() ? $sameKind : $plans;
        }

        if ($plans->isNotEmpty()) {
            $pricing = app(Pricing::class);
            // Si hay dos planes con la misma duración, queda el más barato.
            $byDuration = $plans->sortByDesc('price_usd')
                ->mapWithKeys(fn (Plan $plan) => [$plan->duration_months => $pricing->base($plan, $currency)])
                ->sortKeys()
                ->all();
            $shortest = array_key_first($byDuration);

            return [
                'currency' => $currency,
                'per_month' => $currency->round($byDuration[$shortest] / max(1, $shortest)),
                'by_duration' => $byDuration,
            ];
        }

        $lastRenewal = $this->renewals->sortByDesc('paid_on')->first();
        if ($lastRenewal) {
            return [
                'currency' => $lastRenewal->currency,
                'per_month' => $lastRenewal->currency->round((float) $lastRenewal->amount / max(1, $lastRenewal->months)),
                'by_duration' => [],
            ];
        }

        $initial = $this->initialPayment();
        if ($initial && $initial['amount'] !== null) {
            return [
                'currency' => $initial['currency'],
                'per_month' => $initial['currency']->round($initial['amount'] / max(1, $initial['months'])),
                'by_duration' => [],
            ];
        }

        return null;
    }

    /**
     * Lo que se cobra por renovar estos meses: el plan de esa duración si existe,
     * o el precio por mes multiplicado.
     *
     * @return array{amount: float, currency: Currency}|null
     */
    public function renewalPrice(int $months): ?array
    {
        $pricing = $this->renewalPricing();

        if ($pricing === null) {
            return null;
        }

        return [
            'amount' => $pricing['by_duration'][$months] ?? $pricing['currency']->round($pricing['per_month'] * $months),
            'currency' => $pricing['currency'],
        ];
    }

    /** Vendidas en la tienda a las que todavía no se les puso el correo. */
    public function scopeMissingAccount(Builder $query): void
    {
        $query->whereNull('account_email')->whereDate('expires_on', '>=', today());
    }

    public function scopeExpiringSoon(Builder $query): void
    {
        $query->whereDate('expires_on', '>=', today())->whereDate('expires_on', '<=', today()->addDays(self::EXPIRING_DAYS));
    }

    public function scopeExpired(Builder $query): void
    {
        $query->whereDate('expires_on', '<', today());
    }

    /**
     * @return array{label: string, color: string}
     */
    public function status(): array
    {
        return match (true) {
            $this->expires_on->lt(today()) => ['label' => 'Vencida', 'color' => 'red'],
            blank($this->account_email) => ['label' => 'Falta correo', 'color' => 'amber'],
            $this->expires_on->lte(today()->addDays(self::EXPIRING_DAYS)) => ['label' => 'Vence pronto', 'color' => 'pink'],
            default => ['label' => 'Activa', 'color' => 'green'],
        };
    }

    public function daysLeft(): int
    {
        return (int) today()->diffInDays($this->expires_on, false);
    }

    /** "Netflix de Laura (perfil PIXEL) vence mañana, 18 nov." */
    public function expiryText(): string
    {
        $days = $this->daysLeft();
        $when = match (true) {
            $days < 0 => 'venció el',
            $days === 0 => 'vence HOY,',
            $days === 1 => 'vence mañana,',
            default => "vence en {$days} días,",
        };

        return "{$this->service->name} de {$this->customer_name}"
            .($this->profile_name ? " (perfil {$this->profile_name})" : '')
            ." {$when} ".$this->expires_on->locale('es')->isoFormat('D MMM');
    }

    public function formattedPhone(): ?string
    {
        return Phone::format($this->customer_phone);
    }

    /** Mensaje con los datos de acceso para enviarle al cliente. */
    public function credentialsMessage(): string
    {
        $lines = [
            "Hola {$this->customer_name} 👋, estos son los datos de tu cuenta de *{$this->service->name}*:",
            '',
            "📧 Correo: {$this->account_email}",
        ];

        if (filled($this->account_password)) {
            $lines[] = "🔑 Contraseña: {$this->account_password}";
        }
        if (filled($this->profile_name)) {
            $lines[] = "👤 Tu perfil: {$this->profile_name}";
        }
        if (filled($this->pin)) {
            $lines[] = "🔢 PIN de tu perfil: {$this->pin}";
        }

        $lines[] = "📅 Vence el {$this->expires_on->locale('es')->isoFormat('D [de] MMMM [de] YYYY')}";
        $lines[] = '';
        $lines[] = 'Por favor no cambies la contraseña ni los datos de la cuenta. ¡Gracias por tu compra!';

        return implode("\n", $lines);
    }

    /**
     * Se le debe recordar al cliente: le faltan los días de aviso o menos, o ya venció.
     */
    public function needsReminder(): bool
    {
        return filled($this->customer_phone)
            && $this->daysLeft() <= (int) Setting::get('alert_days');
    }

    /**
     * Datos del recordatorio que se ponen en el mensaje.
     *
     * @return array{nombre: string, plataforma: string, perfil: string, dias: string, fecha: string, hora: string}
     */
    public function reminderValues(): array
    {
        $cutoff = Carbon::createFromFormat('H:i', Setting::get('reminder_time') ?: '18:00');

        return [
            'nombre' => $this->customer_name,
            'plataforma' => mb_strtoupper($this->service->name),
            'perfil' => (string) $this->profile_name,
            'dias' => (string) max(0, $this->daysLeft()),
            'fecha' => $this->expires_on->locale('es')->isoFormat('dddd, D [de] MMMM'),
            'hora' => $cutoff->format('g.i').$cutoff->format('a'),
        ];
    }

    /**
     * Recordatorio de vencimiento para el cliente, con la plantilla de Ajustes.
     * Marcadores: {nombre} {plataforma} {perfil} {dias} {fecha} {hora}.
     */
    public function reminderMessage(): string
    {
        $replacements = [];
        foreach ($this->reminderValues() as $key => $value) {
            $replacements['{'.$key.'}'] = $value;
        }

        // Si no hay perfil, no deja espacios dobles ("su perfil NETFLIX  vence").
        return preg_replace('/[ \t]{2,}/', ' ', strtr(Setting::get('reminder_template'), $replacements));
    }

    /**
     * Variables {{1}}…{{4}} de la plantilla de Meta con la que se avisa al equipo:
     * cuenta (plataforma y perfil), cliente, fecha y hora de corte, y WhatsApp del cliente.
     * Ninguna va vacía porque Meta no lo acepta.
     *
     * @return list<string>
     */
    public function reminderTemplateParameters(): array
    {
        $values = $this->reminderValues();

        return [
            trim($values['plataforma'].' '.$values['perfil']),
            $values['nombre'],
            $values['fecha'].' a las '.$values['hora'],
            $this->formattedPhone() ?? 'sin número',
        ];
    }

    /** Al equipo ya le llegó el aviso automático por WhatsApp para este vencimiento. */
    public function reminderWasSent(): bool
    {
        return $this->reminder_sent_for?->isSameDay($this->expires_on) ?? false;
    }

    public function reminderUrl(): ?string
    {
        return filled($this->customer_phone)
            ? 'https://wa.me/'.$this->customer_phone.'?text='.rawurlencode($this->reminderMessage())
            : null;
    }
}
