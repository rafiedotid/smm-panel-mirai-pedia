<?php

declare(strict_types=1);

return [
    'db' => [
        'host'    => getenv('DB_HOST') ?: '127.0.0.1',
        'port'    => getenv('DB_PORT') ?: '3306',
        'name'    => getenv('DB_NAME') ?: 'ntfvrwfb_blast',
        'user'    => getenv('DB_USER') ?: 'ntfvrwfb_blast',
        'pass'    => getenv('DB_PASS') ?: 'ntfvrwfb_blast',
        'charset' => 'utf8mb4',
    ],

    'app' => [
        'name'             => 'SMM Panel',
        'url'              => getenv('APP_URL') ?: 'http://smmpanel.test',
        'currency'         => 'IDR',
        'api_enabled'      => true,
        'api_rate_limit'   => 60,
        'api_rate_window'  => 60,
        'default_provider' => 'mirai_pedia',
        'maintenance'      => false,
        'timezone'         => 'Asia/Jakarta',
        'debug'            => false,
        'encryption_key'   => getenv('APP_KEY') ?: 'change-me-please',
    ],

    'session' => [
        'lifetime' => 7200,
        'cookie_secure' => false,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
    ],

    'provider' => [
        'mirai_pedia' => [
            'name'       => 'Mirai Pedia',
            'api_url'    => 'https://api.mirai-pedia.com',
            'api_key'    => getenv('MIRAI_API_KEY') ?: '',
            'secret_key' => getenv('MIRAI_SECRET_KEY') ?: '',
            'timeout'    => 30,
        ],
    ],

    'payment' => [
        'duitku' => [
            'merchant_code' => getenv('DUITKU_MERCHANT_CODE') ?: '',
            'api_key'       => getenv('DUITKU_API_KEY') ?: '',
            'env'           => getenv('DUITKU_ENV') ?: 'sandbox',
            'sandbox_url'   => 'https://sandbox.duitku.com/webapi/api',
            'prod_url'      => 'https://passport.duitku.com/webapi/api',
        ],
        'paydisini' => [
            'api_key' => getenv('PAYDISINI_API_KEY') ?: '',
            'api_url' => 'https://api.paydisini.co.id/v1/',
            'timeout' => 30,
        ],
    ],
];