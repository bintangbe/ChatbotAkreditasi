<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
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

    'google_drive' => [
        'client_id'     => env('GOOGLE_DRIVE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),
        'refresh_token' => env('GOOGLE_DRIVE_REFRESH_TOKEN'),
        'folder_id'     => env('GOOGLE_DRIVE_FOLDER_ID'),
    ],

    'n8n' => [
        'webhook_url'    => env('N8N_WEBHOOK_URL', 'http://localhost:5678/webhook/akreditasi-chat'),
        // Dicatat di chat_logs.versi_prompt; naikkan setiap kali prompt di n8n diubah
        'prompt_version' => env('N8N_PROMPT_VERSION', 'v1.0'),
        // Opsional. Kosong = {host webhook}/healthz (dipakai Status Sistem, tidak memanggil LLM)
        'health_url'     => env('N8N_HEALTH_URL'),
    ],
];
