<?php

declare(strict_types=1);

namespace Modules\Metering;

use Catch\Support\Module\Installer as ModuleInstaller;
use Modules\Metering\Providers\MeteringServiceProvider;

class Installer extends ModuleInstaller
{
    protected function info(): array
    {
        return [
            'title' => '用量与结算',
            'name' => 'metering',
            'path' => 'metering',
            'keywords' => '用量, 计价, 预扣, 结算',
            'description' => '模型价格、计价规则、预扣、用量与统一结算',
            'provider' => MeteringServiceProvider::class,
        ];
    }

    protected function requirePackages(): void
    {
    }

    protected function removePackages(): void
    {
    }
}
