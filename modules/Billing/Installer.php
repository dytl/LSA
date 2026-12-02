<?php

declare(strict_types=1);

namespace Modules\Billing;

use Catch\Support\Module\Installer as ModuleInstaller;
use Modules\Billing\Providers\BillingServiceProvider;

class Installer extends ModuleInstaller
{
    protected function info(): array
    {
        return [
            'title' => '套餐与订阅',
            'name' => 'billing',
            'path' => 'billing',
            'keywords' => '套餐, 订阅, 权益',
            'description' => '套餐目录、价格、权益与订阅',
            'provider' => BillingServiceProvider::class,
        ];
    }

    protected function requirePackages(): void
    {
    }

    protected function removePackages(): void
    {
    }
}
