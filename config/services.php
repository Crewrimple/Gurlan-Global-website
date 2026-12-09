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

    'zoho' => [
        'client_id' => env('ZOHO_CLIENT_ID'),
        'client_secret' => env('ZOHO_CLIENT_SECRET'),
        'accounts_url' => rtrim((string) env('ZOHO_ACCOUNTS_URL', 'https://accounts.zoho.eu'), '/'),
        'mail_api_url' => rtrim((string) env('ZOHO_MAIL_API_URL', 'https://mail.zoho.eu'), '/'),
        'imap_host' => env('ZOHO_IMAP_HOST', 'imap.zoho.eu'),
        'imap_port' => (int) env('ZOHO_IMAP_PORT', 993),
        'smtp_host' => env('ZOHO_SMTP_HOST', 'smtp.zoho.eu'),
        'smtp_port' => (int) env('ZOHO_SMTP_PORT', 465),
        'mail_domain' => env('ZOHO_MAIL_DOMAIN', 'gurlanglobal.com'),
        'org_id' => env('ZOHO_ORG_ID'),
    ],

    'captcha' => [
        'provider' => env('CAPTCHA_PROVIDER', 'turnstile'),
        'site_key' => env('CAPTCHA_SITE_KEY'),
        'secret' => env('CAPTCHA_SECRET'),
        'min_score' => (float) env('CAPTCHA_MIN_SCORE', 0.5),
    ],

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4.1-mini'),
        'endpoint' => env('OPENAI_ENDPOINT', 'https://api.openai.com/v1/responses'),
    ],

];
