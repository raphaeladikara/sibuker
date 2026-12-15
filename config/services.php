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

    // Job ETL Pentaho yang dipicu dari tombol "Jalankan ETL" di Ringkasan sistem (App\Support\EtlPentaho).
    'pentaho' => [
        'kitchen' => env('PENTAHO_KITCHEN', 'C:\\pentaho\\data-integration\\Kitchen.bat'),
        'java_home' => env('PENTAHO_JAVA_HOME', 'C:\\dev\\jdk-8'),
        'job' => env('ETL_JOB', dirname(base_path()) . DIRECTORY_SEPARATOR . 'UAS' . DIRECTORY_SEPARATOR . '04_pentaho' . DIRECTORY_SEPARATOR . 'job_etl_sibuker.kjb'),
    ],

];
