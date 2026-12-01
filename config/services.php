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
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Firebase Cloud Messaging (HTTP v1) untuk push notification aplikasi siswa.
    'fcm' => [
        'project_id'  => env('FIREBASE_PROJECT_ID'),
        'credentials' => env('FIREBASE_CREDENTIALS'),
    ],

    'ujian_sso' => [
        'secret'             => env('UJIAN_SSO_SECRET'),
        'ttl'                => 60, // detik
        'verify_per_minute'  => (int) env('UJIAN_SSO_VERIFY_PER_MINUTE', 2000),
        'code_per_minute'    => (int) env('UJIAN_SSO_CODE_PER_MINUTE', 10),
    ],

    'ujian_sync' => [
        'secret' => env('UJIAN_SYNC_SECRET'),
    ],

];
