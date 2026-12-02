<?php

declare(strict_types=1);

namespace Modules\Tenants\Providers;

use Catch\Providers\CatchModuleServiceProvider;

class TenantsServiceProvider extends CatchModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'tenants';
    }
}
