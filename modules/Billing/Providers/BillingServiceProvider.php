<?php

declare(strict_types=1);

namespace Modules\Billing\Providers;

use Catch\Providers\CatchModuleServiceProvider;

class BillingServiceProvider extends CatchModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'billing';
    }
}
