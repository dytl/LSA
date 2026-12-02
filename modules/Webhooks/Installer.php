<?php

declare(strict_types=1);

namespace Modules\Webhooks;

use Catch\Support\Module\Installer as ModuleInstaller;
use Modules\Webhooks\Providers\WebhooksServiceProvider;

class Installer extends ModuleInstaller
{
    protected function info(): array
    {
        return [
            'title' => 'Webhook',
            'name' => 'webhooks',
            'path' => 'webhooks',
            'keywords' => 'webhook, outbox, 投递',
            'description' => 'Outbox 事件、Webhook 投递、签名与重试',
            'provider' => WebhooksServiceProvider::class,
        ];
    }

    protected function requirePackages(): void
    {
    }

    protected function removePackages(): void
    {
    }
}
