<?php

declare(strict_types=1);

namespace Tests;

use Catch\CatchAdmin;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * 让 RefreshDatabase / migrate 能加载 LSA 业务模块迁移。
     */
    protected function setUpTraits()
    {
        $migrator = $this->app->make('migrator');

        foreach (['Products', 'Tenants', 'Billing', 'Credits', 'Metering', 'Commerce', 'Platform'] as $module) {
            $migrator->path(
                CatchAdmin::getModulePath($module, false) . 'database' . DIRECTORY_SEPARATOR . 'migrations'
            );
        }

        return parent::setUpTraits();
    }
}
