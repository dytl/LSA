<?php

declare(strict_types=1);

namespace Modules\Products;

use Catch\Support\Module\Installer as ModuleInstaller;
use Modules\Products\Providers\ProductsServiceProvider;

class Installer extends ModuleInstaller
{
    protected function info(): array
    {
        return [
            'title' => '产品管理',
            'name' => 'products',
            'path' => 'products',
            'keywords' => '产品, 凭证, 接入',
            'description' => 'LSA 产品注册、凭证生命周期与接入配置',
            'provider' => ProductsServiceProvider::class,
        ];
    }

    protected function requirePackages(): void
    {
    }

    protected function removePackages(): void
    {
    }
}
