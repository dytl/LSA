<?php

declare(strict_types=1);

namespace Modules\Commerce\Providers;

use Catch\Providers\CatchModuleServiceProvider;

class CommerceServiceProvider extends CatchModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'commerce';
    }
}
