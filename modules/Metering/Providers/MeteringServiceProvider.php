<?php

declare(strict_types=1);

namespace Modules\Metering\Providers;

use Catch\Providers\CatchModuleServiceProvider;

class MeteringServiceProvider extends CatchModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'metering';
    }
}
