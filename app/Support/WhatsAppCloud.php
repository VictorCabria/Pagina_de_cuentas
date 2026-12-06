<?php

namespace App\Support;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Envío directo por la API oficial de WhatsApp (Cloud API de Meta).
 * Fuera de la ventana de 24 h, Meta solo deja enviar plantillas aprobadas.
 */
class WhatsAppCloud
{
    /** Hay token, número y plantilla en el .env. */
    public function isConfigured(): bool
    {
        return filled(config('services.whatsapp.token'))
            && filled(config('services.whatsapp.phone_number_id'))
            && filled(config('services.whatsapp.reminder_template'));
    }

    /**
     * Envía la plantilla de recordatorio con sus variables {{1}}, {{2}}… en orden.
     *
     * @param  list<string>  $parameters
     *
     * @throws RequestException si Meta rechaza el envío
     */
    public function sendReminder(string $phone, array $parameters): void
    {
        $config = config('services.whatsapp');

        Http::withToken($config['token'])
            ->timeout(10)
            ->post("https://graph.facebook.com/{$config['version']}/{$config['phone_number_id']}/messages", [
                'messaging_product' => 'whatsapp',
                'to' => $phone,
                'type' => 'template',
                'template' => [
                    'name' => $config['reminder_template'],
                    'language' => ['code' => $config['language']],
                    'components' => [[
                        'type' => 'body',
                        'parameters' => array_map(fn (string $text): array => ['type' => 'text', 'text' => $text], $parameters),
                    ]],
                ],
            ])
            ->throw();
    }
}
