<?php

declare(strict_types=1);

namespace Modules\Commerce;

use Catch\Support\Module\Installer as ModuleInstaller;
use Modules\Commerce\Providers\CommerceServiceProvider;

class Installer extends ModuleInstaller
{
    protected function info(): array
    {
        return [
            'title' => '订单与支付',
            'name' => 'commerce',
            'path' => 'commerce',
            'keywords' => '订单, 支付, 退款, 充值',
            'description' => '套餐订单、积分充值、支付交易与退款',
            'provider' => CommerceServiceProvider::class,
        ];
    }

    protected function requirePackages(): void
    {
    }

    protected function removePackages(): void
    {
    }
}
