<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | 积分预扣运营参数
    |--------------------------------------------------------------------------
    |
    | 补充预扣的次数与累计上限由平台配置，不在业务代码中写死。
    | max_reserved_credits 为 0 表示不限制累计冻结额度。
    |
    */
    'reservations' => [
        'max_topup_attempts' => (int) env('LSA_RESERVATION_MAX_TOPUP_ATTEMPTS', 5),
        'max_reserved_credits' => (int) env('LSA_RESERVATION_MAX_RESERVED_CREDITS', 0),
    ],

    /*
    |--------------------------------------------------------------------------
    | 订单与支付
    |--------------------------------------------------------------------------
    */
    'orders' => [
        'payment_expires_minutes' => (int) env('LSA_ORDER_PAYMENT_EXPIRES_MINUTES', 30),
        // 逗号分隔的域名白名单；为空时不校验 return_url 域名。
        'allowed_return_hosts' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('LSA_ORDER_RETURN_HOSTS', '')),
        ))),
    ],

    'payments' => [
        'default' => (string) env('LSA_PAYMENT_GATEWAY', 'sandbox'),

        'gateways' => [
            'sandbox' => [
                'secret' => (string) env('LSA_PAYMENT_SANDBOX_SECRET', 'lsa-sandbox-secret'),
            ],
        ],
    ],

    'webhooks' => [
        'max_attempts' => (int) env('LSA_WEBHOOK_MAX_ATTEMPTS', 5),
        'timeout_seconds' => (int) env('LSA_WEBHOOK_TIMEOUT_SECONDS', 10),
    ],
];
