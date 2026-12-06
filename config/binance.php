<?php

return [
    'default_environment' => env('BINANCE_DEFAULT_ENV', 'production'),
    'recv_window' => (int) env('BINANCE_RECV_WINDOW', 5000),
    'timeout' => (int) env('BINANCE_REQUEST_TIMEOUT', 20),
    'ca_bundle' => env('BINANCE_CA_BUNDLE'),

    'endpoints' => [
        'production' => [
            'spot_base_url' => 'https://api.binance.com',
            'pay_base_url' => 'https://bpay.binanceapi.com',
        ],
        'testnet' => [
            'spot_base_url' => 'https://testnet.binance.vision',
            'pay_base_url' => 'https://bpay.binanceapi.com',
        ],
    ],

    'modules' => [
        'pay' => 'Binance Pay',
        'p2p' => 'P2P / C2C',
        'spot' => 'Trading Spot',
        'wallet' => 'Billetera (Depósitos, Retiros y Transferencias)',
    ],

    'default_spot_symbols' => [
        'BTCUSDT',
        'ETHUSDT',
        'BNBUSDT',
        'SOLUSDT',
        'XRPUSDT',
        'TRXUSDT',
    ],

    // Tipos oficiales documentados en GET /sapi/v1/asset/transfer
    'universal_transfer_types' => [
        'MAIN_FUNDING',
        'FUNDING_MAIN',
        'MAIN_UMFUTURE',
        'UMFUTURE_MAIN',
        'MAIN_MARGIN',
        'MARGIN_MAIN',
        'FUNDING_UMFUTURE',
        'UMFUTURE_FUNDING',
    ],
];
