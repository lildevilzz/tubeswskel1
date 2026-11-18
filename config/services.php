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

    'jena' => [
        'sparql_endpoint' => env('JENA_SPARQL_ENDPOINT'),
        'ontology_ns'     => env('JENA_ONTOLOGY_NS', 'https://XtraHealth.id/rs-sumut/ontology#'),
        'data_ns'         => env('JENA_DATA_NS', 'https://XtraHealth.id/rs-sumut/data/'),
        'cache_menit'     => env('JENA_CACHE_MENIT', 10),
    ],

];
