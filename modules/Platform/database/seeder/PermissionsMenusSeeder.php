<?php

declare(strict_types=1);

use Illuminate\Database\Seeder;
use Modules\Common\Support\ImportPermissions;

/**
 * 平台运营菜单。
 *
 * 幂等导入：重复执行不会产生重复菜单。
 */
return new class extends Seeder
{
    public function run(): void
    {
        ImportPermissions::import($this->menus());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function menus(): array
    {
        $now = time();

        $definitions = [
            [
                'name' => 'Webhook 配置',
                'route' => 'webhook-endpoints',
                'mark' => 'WebhookEndpoints',
                'icon' => 'arrow-path',
                'component' => '/platform/webhookEndpoints/index.vue',
                'actions' => [
                    'index' => '列表',
                    'store' => '新增',
                    'show' => '读取',
                    'update' => '更新',
                    'destroy' => '删除',
                ],
            ],
            [
                'name' => 'Webhook 投递日志',
                'route' => 'webhook-deliveries',
                'mark' => 'WebhookDeliveries',
                'icon' => 'paper-airplane',
                'component' => '/platform/webhookDeliveries/index.vue',
                'actions' => [
                    'index' => '列表',
                    'show' => '读取',
                    'retry' => '重新投递',
                ],
            ],
            [
                'name' => 'Outbox 事件',
                'route' => 'outbox-events',
                'mark' => 'OutboxEvents',
                'icon' => 'queue-list',
                'component' => '/platform/outboxEvents/index.vue',
                'actions' => [
                    'index' => '列表',
                    'show' => '读取',
                ],
            ],
            [
                'name' => '审计日志',
                'route' => 'audit-logs',
                'mark' => 'AuditLogs',
                'icon' => 'document-magnifying-glass',
                'component' => '/platform/auditLogs/index.vue',
                'actions' => [
                    'index' => '列表',
                    'show' => '读取',
                ],
            ],
            [
                'name' => '运营统计',
                'route' => 'statistics',
                'mark' => 'Statistics',
                'icon' => 'chart-bar',
                'component' => '/platform/statistics/index.vue',
                'actions' => [
                    'index' => '查看',
                ],
            ],
            [
                'name' => '待补扣管理',
                'route' => 'pending-topups',
                'mark' => 'PendingTopups',
                'icon' => 'exclamation-triangle',
                'component' => '/platform/pendingTopups/index.vue',
                'actions' => [
                    'index' => '列表',
                ],
            ],
        ];

        $children = [];

        foreach ($definitions as $index => $definition) {
            $actions = [];
            $sort = 1;

            foreach ($definition['actions'] as $action => $label) {
                $actions[] = [
                    'parent_id' => 0,
                    'permission_name' => $label,
                    'route' => '',
                    'icon' => '',
                    'module' => 'platform',
                    'permission_mark' => $definition['mark'] . '@' . $action,
                    'component' => '',
                    'redirect' => '',
                    'keepalive' => 1,
                    'type' => 3,
                    'hidden' => 1,
                    'sort' => $sort++,
                    'active_menu' => '',
                    'creator_id' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                    'deleted_at' => 0,
                ];
            }

            $children[] = [
                'parent_id' => 0,
                'permission_name' => $definition['name'],
                'route' => $definition['route'],
                'icon' => $definition['icon'],
                'module' => 'platform',
                'permission_mark' => $definition['mark'],
                'component' => $definition['component'],
                'redirect' => null,
                'keepalive' => 1,
                'type' => 2,
                'hidden' => 1,
                'sort' => $index + 1,
                'active_menu' => '',
                'creator_id' => 1,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => 0,
                'children' => $actions,
            ];
        }

        return [[
            'parent_id' => 0,
            'permission_name' => '平台运营',
            'route' => '/platform',
            'icon' => 'chart-bar-square',
            'module' => 'platform',
            'permission_mark' => '',
            'component' => '/web/layout/index.vue',
            'redirect' => null,
            'keepalive' => 1,
            'type' => 1,
            'hidden' => 1,
            'sort' => 8,
            'active_menu' => '',
            'creator_id' => 1,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => 0,
            'children' => $children,
        ]];
    }
};
