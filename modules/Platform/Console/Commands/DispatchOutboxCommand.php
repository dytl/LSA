<?php

declare(strict_types=1);

namespace Modules\Platform\Console\Commands;

use Illuminate\Console\Command;
use Modules\Platform\Services\WebhookDispatcher;

/**
 * 扫描并投递 Outbox 事件。
 */
class DispatchOutboxCommand extends Command
{
    protected $signature = 'lsa:outbox:dispatch {--limit=100}';

    protected $description = '投递待发送的 LSA Outbox Webhook 事件';

    public function handle(WebhookDispatcher $dispatcher): int
    {
        $count = $dispatcher->dispatchPending((int) $this->option('limit'));

        $this->info('processed outbox events: ' . $count);

        return self::SUCCESS;
    }
}
