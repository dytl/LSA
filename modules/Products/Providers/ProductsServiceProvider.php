<?php

declare(strict_types=1);

namespace Modules\Products\Providers;

use Catch\Providers\CatchModuleServiceProvider;

class ProductsServiceProvider extends CatchModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'products';
    }
}
