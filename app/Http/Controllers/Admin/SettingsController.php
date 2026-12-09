<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\ExchangeRate;
use App\Support\ExpiryAlerts;
use App\Support\Phone;
use App\Support\WhatsAppCloud;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class SettingsController extends Controller
{
    public function edit(ExchangeRate $exchangeRate): View
    {
        return view('admin.settings', [
            'settings' => collect(Setting::DEFAULTS)->map(fn ($_, $key) => Setting::get($key)),
            'exchangeRate' => $exchangeRate,
        ]);
    }

    public function update(Request $request, ExchangeRate $exchangeRate): RedirectResponse
    {
        $data = $request->validate([
            'store_name' => ['required', 'string', 'max:60'],
            'rate_mode' => ['required', Rule::in(['auto', 'manual'])],
            'usd_to_cop' => ['exclude_unless:rate_mode,manual', 'required', 'numeric', 'min:1', 'max:100000'],
            'default_currency' => ['required', Rule::enum(Currency::class)],
            'whatsapp' => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'business_open' => ['required', 'date_format:H:i'],
            'business_close' => ['required', 'date_format:H:i'],
            'alert_days' => ['nullable', 'integer', 'min:0', 'max:30'],
            'reminder_time' => ['nullable', 'date_format:H:i'],
            'reminder_template' => ['nullable', 'string', 'max:1500'],
            'alert_phone_1_code' => ['nullable', 'required_with:alert_phone_1_number', 'regex:/^\+?[0-9]{1,4}$/'],
            'alert_phone_1_number' => ['nullable', 'required_with:alert_phone_1_code', 'regex:/^[0-9 -]{6,15}$/'],
            'alert_phone_2_code' => ['nullable', 'required_with:alert_phone_2_number', 'regex:/^\+?[0-9]{1,4}$/'],
            'alert_phone_2_number' => ['nullable', 'required_with:alert_phone_2_code', 'regex:/^[0-9 -]{6,15}$/'],
        ], [
            'alert_phone_1_code' => 'Escribe el indicativo, p. ej. +57.',
            'alert_phone_2_code' => 'Escribe el indicativo, p. ej. +507.',
            'alert_phone_1_number' => 'Escribe el número sin indicativo, p. ej. 350 624 1755.',
            'alert_phone_2_number' => 'Escribe el número sin indicativo, p. ej. 6958 8815.',
            'whatsapp.regex' => 'Escribe solo números con el indicativo, p. ej. +57 300 123 4567.',
            'reminder_time.date_format' => 'Escribe la hora como 18:00.',
            'business_open.date_format' => 'Escribe la hora como 08:00.',
            'business_close.date_format' => 'Escribe la hora como 23:00.',
        ]);

        $data['whatsapp'] = preg_replace('/\D/', '', $data['whatsapp'] ?? '');
        $data['alert_days'] = (string) ($data['alert_days'] ?? 3);
        $data['reminder_time'] ??= Setting::DEFAULTS['reminder_time'];
        foreach ([1, 2] as $slot) {
            $code = preg_replace('/\D/', '', Arr::pull($data, "alert_phone_{$slot}_code") ?? '');
            $number = preg_replace('/\D/', '', Arr::pull($data, "alert_phone_{$slot}_number") ?? '');
            $data["reminder_phone_{$slot}"] = $number === '' ? '' : "{$code} {$number}";
        }
        // Vacía = vuelve al mensaje original.
        $data['reminder_template'] = filled($data['reminder_template'] ?? null)
            ? str_replace("\r\n", "\n", trim($data['reminder_template']))
            : Setting::DEFAULTS['reminder_template'];

        Setting::put($data);

        if ($data['rate_mode'] === 'auto') {
            $exchangeRate->refresh();
        }

        return redirect()->route('admin.settings.edit')->with('status', 'Ajustes guardados.');
    }

    /**
     * TEMPORAL: manda un aviso de ejemplo a los números del equipo para probar en producción
     * la conexión con Meta, y dice si ya se corrió la migración de los avisos.
     */
    public function testWhatsApp(ExpiryAlerts $alerts, WhatsAppCloud $whatsApp): RedirectResponse
    {
        $lines = [];

        if (! $whatsApp->isConfigured()) {
            $lines[] = '✗ Faltan WHATSAPP_TOKEN o WHATSAPP_PHONE_NUMBER_ID en las variables.';
        } elseif ($alerts->recipients() === []) {
            $lines[] = '✗ No hay números del equipo: llénalos y guarda los ajustes.';
        } else {
            $parameters = [
                'NETFLIX PRUEBA',
                'Cliente Prueba',
                today()->addDays(3)->locale('es')->isoFormat('dddd, D [de] MMMM').' a las 6.00pm',
                '+57 300 111 2233',
            ];

            foreach ($alerts->recipients() as $phone) {
                try {
                    $whatsApp->sendReminder($phone, $parameters);
                    $lines[] = '✓ Enviado a '.Phone::format($phone).'.';
                } catch (Throwable $exception) {
                    $reason = $exception instanceof RequestException
                        ? ($exception->response->json('error.message') ?? $exception->getMessage())
                        : $exception->getMessage();
                    $lines[] = '✗ '.Phone::format($phone).': '.$reason;
                }
            }
        }

        $lines[] = Schema::hasColumn('subscriptions', 'reminder_sent_for')
            ? '✓ Base de datos lista.'
            : '✗ Falta la migración (columna reminder_sent_for).';

        return redirect()->route('admin.settings.edit')->with('status', implode(' · ', $lines));
    }

    /** Pide la tasa del mercado en este momento, sin esperar a la próxima hora. */
    public function refreshRate(ExchangeRate $exchangeRate): RedirectResponse
    {
        $status = $exchangeRate->refresh()
            ? 'Tasa actualizada: 1 USD = '.Currency::COP->format($exchangeRate->current()).' COP.'
            : 'No se pudo consultar la tasa ahora mismo. Se mantiene la última conocida.';

        return redirect()->route('admin.settings.edit')->with('status', $status);
    }
}
