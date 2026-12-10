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
