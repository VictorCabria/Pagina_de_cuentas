<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    | Enlace /cron/avisos: lo llama un cron externo (Vercel Cron, cron-job.org)
    | con "Authorization: Bearer <secreto>" o "?token=<secreto>".
    */
    'cron' => [
        'secret' => env('CRON_SECRET'),
    ],

    /*
    | Recordatorios automáticos por la API oficial de WhatsApp (Meta).
    | Sin token o sin ID del número, no se envía nada y queda el botón manual.
    */
    'whatsapp' => [
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'reminder_template' => env('WHATSAPP_REMINDER_TEMPLATE', 'recordatorio_vencimiento'),
        'language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'es'),
        'version' => env('WHATSAPP_API_VERSION', 'v23.0'),
    ],

];
