<?php

declare(strict_types=1);

namespace Modules\Credits;

use Catch\Support\Module\Installer as ModuleInstaller;
use Modules\Credits\Providers\CreditsServiceProvider;

class Installer extends ModuleInstaller
{
    protected function info(): array
    {
        return [
            'title' => '积分钱包',
            'name' => 'credits',
            'path' => 'credits',
            'keywords' => '钱包, 积分, 批次, 账本',
            'description' => '积分钱包、批次、FEFO 与追加式账本',
            'provider' => CreditsServiceProvider::class,
        ];
    }

    protected function requirePackages(): void
    {
    }

    protected function removePackages(): void
    {
    }
}
