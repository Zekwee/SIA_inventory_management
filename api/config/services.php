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

    'erp' => [
        'inventory' => [
            'url' => env('INVENTORY_API_URL'),
            'token' => env('INVENTORY_API_TOKEN'),
        ],
        'supply' => [
            'url' => env('SUPPLY_API_URL'),
            'token' => env('SUPPLY_API_TOKEN'),
        ],
        'hrm' => [
            'url' => env('HRM_API_URL'),
            'token' => env('HRM_API_TOKEN'),
        ],
        'payroll' => [
            'url' => env('PAYROLL_API_URL'),
            'token' => env('PAYROLL_API_TOKEN'),
        ],
        'accounting' => [
            'url' => env('ACCOUNTING_API_URL'),
            'token' => env('ACCOUNTING_API_TOKEN'),
        ],
    ],

];
