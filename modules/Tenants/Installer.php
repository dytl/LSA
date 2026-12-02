<?php

declare(strict_types=1);

namespace Modules\Tenants;

use Catch\Support\Module\Installer as ModuleInstaller;
use Modules\Tenants\Providers\TenantsServiceProvider;

class Installer extends ModuleInstaller
{
    protected function info(): array
    {
        return [
            'title' => '租户与身份映射',
            'name' => 'tenants',
            'path' => 'tenants',
            'keywords' => '租户, 映射, 身份',
            'description' => 'LSA 商业化租户、成员与产品租户/用户映射',
            'provider' => TenantsServiceProvider::class,
        ];
    }

    protected function requirePackages(): void
    {
    }

    protected function removePackages(): void
    {
    }
}
