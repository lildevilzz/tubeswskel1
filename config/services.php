<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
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

    // APACHE JENA FUSEKI
    'jena' => [
        'sparql_endpoint' => env('JENA_SPARQL_ENDPOINT'),
        'ontology_ns' => env(
            'JENA_ONTOLOGY_NS',
            'https://XtraHealth.id/rs-sumut/ontology#'
        ),
        'data_ns' => env(
            'JENA_DATA_NS',
            'https://XtraHealth.id/rs-sumut/data/'
        ),
        'cache_menit' => env('JENA_CACHE_MENIT', 10),
    ],

    // GOOGLE MAPS API
    'google_maps' => [
        'key' => env('GOOGLE_MAPS_API_KEY'),
    ],

    // GROQ AI - XTRABOT
    'groq' => [
        'api_key' => env('GROQ_API_KEY'),
        'model' => env('GROQ_MODEL', 'openai/gpt-oss-120b'),
        'url' => env(
            'GROQ_URL',
            'https://api.groq.com/openai/v1/chat/completions'
        ),
    ],

];
