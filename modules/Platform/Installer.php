<?php

declare(strict_types=1);

namespace Modules\Platform;

use Catch\Support\Module\Installer as ModuleInstaller;
use Modules\Platform\Providers\PlatformServiceProvider;

class Installer extends ModuleInstaller
{
    protected function info(): array
    {
        return [
            'title' => '平台运营',
            'name' => 'platform',
            'path' => 'platform',
            'keywords' => 'Webhook, Outbox, 审计, 统计',
            'description' => '事件通知、投递日志、审计与运营统计',
            'provider' => PlatformServiceProvider::class,
        ];
    }

    protected function requirePackages(): void
    {
    }

    protected function removePackages(): void
    {
    }
}
