<?php

declare(strict_types=1);

namespace Modules\Webhooks\Providers;

use Catch\Providers\CatchModuleServiceProvider;

class WebhooksServiceProvider extends CatchModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'webhooks';
    }
}
