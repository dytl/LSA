<?php

declare(strict_types=1);

namespace Modules\Platform\Providers;

use Catch\Providers\CatchModuleServiceProvider;
use Modules\Platform\Console\Commands\CheckConsistencyCommand;
use Modules\Platform\Console\Commands\DispatchOutboxCommand;

class PlatformServiceProvider extends CatchModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'platform';
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                DispatchOutboxCommand::class,
                CheckConsistencyCommand::class,
            ]);
        }
    }
}
