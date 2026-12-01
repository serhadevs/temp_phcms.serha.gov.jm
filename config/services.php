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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],
    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
    ],

    'payment_gateway' => [
        'webhook_secret' => env('PAYMENT_GATEWAY_WEBHOOK_SECRET'),
        'default_facility_id' => (int) env('ONLINE_PAYMENT_FACILITY_ID', 3),
        'system_cashier_user_id' => (int) env('ONLINE_PAYMENT_CASHIER_USER_ID', 124),
        'online_payment_type_id' => (int) env('ONLINE_PAYMENT_TYPE_ID', 1),
    ],

];
