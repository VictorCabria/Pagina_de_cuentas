<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\SubscriptionExpiring;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Busca las cuentas que vencen pronto y deja el aviso en el panel (campana y alerta).
 * Si la API de WhatsApp está configurada, además manda el aviso a los dos números del equipo
 * puestos en Ajustes (no al cliente); el admin decide luego si le escribe con el botón verde.
 * Cada vencimiento se avisa una sola vez.
 */
class ExpiryAlerts
{
    /** Marca para no revisar en cada petición del panel. */
    private const THROTTLE_KEY = 'expiry-alerts.checked';

    /** Evita que el cron y el panel envíen el mismo recordatorio a la vez. */
    private const SENDING_LOCK = 'expiry-alerts.sending';

    public function __construct(private WhatsAppCloud $whatsApp) {}

    /**
     * Números del equipo que reciben los avisos automáticos.
     *
     * @return list<string>
     */
    public function recipients(): array
    {
        return collect(['reminder_phone_1', 'reminder_phone_2'])
            ->map(fn (string $key): string => preg_replace('/\D/', '', (string) Setting::get($key)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function days(): int
    {
        return max(0, (int) (Setting::get('alert_days') ?? 3));
    }

    /** Cuentas que vencen desde hoy hasta dentro de los días de aviso. */
    public function expiringCount(): int
    {
        return Subscription::query()
            ->whereDate('expires_on', '>=', today())
            ->whereDate('expires_on', '<=', today()->addDays($this->days()))
            ->count();
    }

    /**
     * Revisa como mucho una vez por hora (se llama en cada carga del panel).
     */
    public function runIfDue(): void
    {
        if (Cache::add(self::THROTTLE_KEY, true, now()->addHour())) {
            $this->run();
        }
    }

    /**
     * @return Collection<int, Subscription> las cuentas avisadas en esta corrida
     */
    public function run(): Collection
    {
        $due = Subscription::with('service')
            ->whereDate('expires_on', '>=', today())
            ->whereDate('expires_on', '<=', today()->addDays($this->days()))
            ->where(fn ($query) => $query->whereNull('expiry_alerted_for')->orWhereColumn('expiry_alerted_for', '!=', 'expires_on'))
            ->orderBy('expires_on')
            ->get();

        if ($due->isNotEmpty()) {
            $admins = User::all();
            foreach ($due as $subscription) {
                Notification::send($admins, new SubscriptionExpiring($subscription));
                $subscription->forceFill(['expiry_alerted_for' => $subscription->expires_on])->save();
            }
        }

        $this->sendWhatsAppReminders();

        return $due;
    }

    /**
     * Envía por la API de WhatsApp a los números del equipo un aviso por cada cuenta por vencer,
     * solo en horario de atención. Una cuenta queda avisada si le llegó al menos a uno; si no le
     * llegó a nadie, queda pendiente y se reintenta en la siguiente revisión.
     *
     * @return int cuántas cuentas se avisaron
     */
    public function sendWhatsAppReminders(): int
    {
        $recipients = $this->recipients();

        if ($recipients === [] || ! $this->whatsApp->isConfigured() || ! BusinessHours::fromSettings()->isOpen()) {
            return 0;
        }

        return (int) Cache::lock(self::SENDING_LOCK, 120)->get(function () use ($recipients): int {
            $pending = Subscription::with('service')
                ->whereDate('expires_on', '>=', today())
                ->whereDate('expires_on', '<=', today()->addDays($this->days()))
                ->where(fn ($query) => $query->whereNull('reminder_sent_for')->orWhereColumn('reminder_sent_for', '!=', 'expires_on'))
                ->get();

            $sent = 0;
            foreach ($pending as $subscription) {
                $delivered = false;
                foreach ($recipients as $phone) {
                    try {
                        $this->whatsApp->sendReminder($phone, $subscription->reminderTemplateParameters());
                        $delivered = true;
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                }

                if (! $delivered) {
                    continue;
                }

                $subscription->forceFill(['reminder_sent_for' => $subscription->expires_on])->save();
                $sent++;
            }

            return $sent;
        });
    }
}
