<?php

declare(strict_types=1);

namespace Modules\Credits\Providers;

use Catch\Providers\CatchModuleServiceProvider;

class CreditsServiceProvider extends CatchModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'credits';
    }
}
