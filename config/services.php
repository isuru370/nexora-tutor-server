<?php

return [

    /*
    |--------------------------------------------------------------------------
    | SMS (one platform account for every teacher)
    |--------------------------------------------------------------------------
    |
    | driver   log      write the SMS to storage/logs (local development)
    |          chatbiz  ChatBiz  (https://smssender.chatbiz.net/v1)
    |          sendlk   send.lk  (https://sms.send.lk/api/v3)
    |
    */

    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
        'base_url' => env('SMS_BASE_URL'),
        'user_id' => env('SMS_USER_ID'),
        'api_key' => env('SMS_API_KEY'),
        'sender_id' => env('SMS_SENDER_ID', 'NexoraEDU'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Nexora super admins (web /admin)
    |--------------------------------------------------------------------------
    |
    | Mobile numbers that are super admins (comma separated). They log in with
    | the SMS code like everyone, and then with a code sent to their email
    | (every login). If the admin has no email on the account, the code goes
    | to NEXORA_ADMIN_EMAIL.
    |
    */

    // Database backups (php artisan nexora:backup, every night at 02:15)
    'google_drive' => [
        'client_id' => env('GOOGLE_DRIVE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),
        'refresh_token' => env('GOOGLE_DRIVE_REFRESH_TOKEN'),
        'folder_id' => env('GOOGLE_DRIVE_FOLDER_ID'),
    ],

    'backup' => [
        'keep_days' => (int) env('BACKUP_KEEP_DAYS', 30),
        'mysqldump' => env('MYSQLDUMP_PATH'),     // empty: mysqldump on the PATH
        'connection' => env('BACKUP_CONNECTION'), // empty: the default connection
    ],

    'nexora' => [
        'super_admins' => array_filter(array_map('trim', explode(',', (string) env('NEXORA_SUPER_ADMINS', '0768971213')))),
        'admin_email' => env('NEXORA_ADMIN_EMAIL'),
        // Behind Cloudflare / a load balancer: TRUSTED_PROXIES=* (or the proxy IPs)
        'trusted_proxies' => env('TRUSTED_PROXIES'),
        // Chrome / Edge for real PDF files (empty: found by itself)
        'chrome_path' => env('CHROME_PATH'),
        // Shown to tutors: "call Nexora" (e.g. when ID cards run low)
        'contact_phone' => env('NEXORA_CONTACT_PHONE', '0768971213'),
        // The Play Store link on the home page (empty = the button is hidden)
        'play_url' => env('NEXORA_PLAY_URL'),
        // "Today" for class days (past days cannot be changed)
        'timezone' => env('NEXORA_TIMEZONE', 'Asia/Colombo'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Login OTP
    |--------------------------------------------------------------------------
    */

    'otp' => [
        'length' => 6,
        'expires_minutes' => (int) env('OTP_EXPIRES_MINUTES', 5),
        'max_attempts' => 5,
        // How many codes one number may ask for, per window
        'max_requests' => (int) env('OTP_MAX_REQUESTS', 3),
        'request_window_minutes' => 10,
        // Fixed code for app store review / demo numbers (comma separated).
        // Never set in production for real numbers.
        'test_numbers' => array_filter(explode(',', (string) env('OTP_TEST_NUMBERS', ''))),
        'test_code' => env('OTP_TEST_CODE'),
    ],

];
