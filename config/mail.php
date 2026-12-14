<?php

/*
|--------------------------------------------------------------------------
| Mail (email codes for tutors and the Nexora admin)
|--------------------------------------------------------------------------
|
| Works with the hosting team's .env keys:
|
|   MAIL_MAILER=smtp
|   MAIL_HOST=mail.example.com
|   MAIL_PORT=465 (ssl) or 587 (tls)
|   MAIL_USERNAME= / MAIL_PASSWORD=
|   MAIL_ENCRYPTION=ssl | tls | null
|   MAIL_FROM_ADDRESS= / MAIL_FROM_NAME=
|
| Laravel 11+ reads MAIL_SCHEME, not MAIL_ENCRYPTION, so we turn it here:
| ssl -> smtps (port 465), anything else -> smtp (STARTTLS when the server offers it).
|
*/

$encryption = strtolower((string) env('MAIL_ENCRYPTION', ''));
$scheme = env('MAIL_SCHEME') ?: ($encryption === 'ssl' ? 'smtps' : (filled($encryption) && $encryption !== 'null' ? 'smtp' : null));

return [

    'default' => env('MAIL_MAILER', 'log'),

    'mailers' => [

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => $scheme,
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => (int) env('MAIL_PORT', 587),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => 20,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => ['smtp', 'log'],
            'retry_after' => 60,
        ],

    ],

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'no-reply@nexorait.lk'),
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Nexora Tutor')),
    ],

    'markdown' => [
        'theme' => 'default',
        'paths' => [resource_path('views/vendor/mail')],
    ],

];
