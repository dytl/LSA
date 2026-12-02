<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers;

use Catch\Base\CatchController;
use Modules\Platform\Services\StatisticsService;

/**
 * 运营统计。
 */
class StatisticsController extends CatchController
{
    public function overview(StatisticsService $statistics): array
    {
        return $statistics->overview();
    }
}
