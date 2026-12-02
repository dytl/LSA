<?php

declare(strict_types=1);

use Illuminate\Database\Seeder;
use Modules\Common\Support\ImportPermissions;

/**
 * LSA 全量后台菜单。
 *
 * 幂等导入：按 permission_name + module + permission_mark 去重，可重复执行。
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

        $groups = [
            [
                'name' => '产品管理',
                'route' => '/product',
                'icon' => 'cube',
                'sort' => 9,
                'children' => [
                    [
                        'name' => '产品列表',
                        'route' => 'products',
                        'mark' => 'Product',
                        'icon' => 'rectangle-stack',
                        'component' => '/products/index.vue',
                        'actions' => ['index' => '列表', 'store' => '新增', 'show' => '读取', 'update' => '更新', 'destroy' => '删除'],
                    ],
                    [
                        'name' => '产品凭证',
                        'route' => 'product-credentials',
                        'mark' => 'ProductCredential',
                        'icon' => 'key',
                        'component' => '/products/index.vue',
                        'actions' => ['index' => '凭证列表', 'store' => '签发', 'rotate' => '轮换', 'disable' => '停用', 'revoke' => '吊销'],
                    ],
                ],
            ],
            [
                'name' => '租户管理',
                'route' => '/tenant',
                'icon' => 'building-office-2',
                'sort' => 10,
                'children' => [
                    [
                        'name' => '租户列表',
                        'route' => 'tenants',
                        'mark' => 'Tenant',
                        'icon' => 'users',
                        'component' => '/tenants/index.vue',
                        'actions' => ['index' => '列表', 'store' => '新增', 'show' => '读取', 'update' => '更新', 'destroy' => '删除'],
                    ],
                    [
                        'name' => '产品租户映射',
                        'route' => 'product-tenants',
                        'mark' => 'ProductTenant',
                        'icon' => 'link',
                        'component' => '/tenants/productTenants/index.vue',
                        'actions' => ['index' => '列表', 'store' => '新增', 'destroy' => '删除'],
                    ],
                    [
                        'name' => '用户映射',
                        'route' => 'user-mappings',
                        'mark' => 'ProductUserMapping',
                        'icon' => 'user-circle',
                        'component' => '/tenants/userMappings/index.vue',
                        'actions' => ['index' => '列表', 'store' => '新增', 'destroy' => '删除'],
                    ],
                    [
                        'name' => 'LSA 用户',
                        'route' => 'lsa-users',
                        'mark' => 'LsaUser',
                        'icon' => 'identification',
                        'component' => '/tenants/lsaUsers/index.vue',
                        'actions' => ['index' => '列表', 'show' => '读取'],
                    ],
                ],
            ],
            [
                'name' => '订阅计费',
                'route' => '/billing',
                'icon' => 'credit-card',
                'sort' => 11,
                'children' => [
                    [
                        'name' => '套餐管理',
                        'route' => 'plans',
                        'mark' => 'Plan',
                        'icon' => 'tag',
                        'component' => '/billing/plans/index.vue',
                        'actions' => ['index' => '列表', 'store' => '新增', 'show' => '读取', 'update' => '更新', 'destroy' => '删除'],
                    ],
                    [
                        'name' => '权益管理',
                        'route' => 'entitlements',
                        'mark' => 'Entitlement',
                        'icon' => 'shield-check',
                        'component' => '/billing/entitlements/index.vue',
                        'actions' => ['index' => '列表', 'store' => '新增', 'show' => '读取', 'update' => '更新', 'destroy' => '删除'],
                    ],
                    [
                        'name' => '订阅记录',
                        'route' => 'subscriptions',
                        'mark' => 'Subscription',
                        'icon' => 'arrow-path-rounded-square',
                        'component' => '/billing/subscriptions/index.vue',
                        'actions' => ['index' => '列表', 'show' => '读取', 'activate' => '激活', 'renew' => '续费', 'pause' => '暂停', 'cancel' => '取消'],
                    ],
                ],
            ],
            [
                'name' => '积分管理',
                'route' => '/credit',
                'icon' => 'banknotes',
                'sort' => 12,
                'children' => [
                    [
                        'name' => '积分钱包',
                        'route' => 'wallets',
                        'mark' => 'CreditAdmin',
                        'icon' => 'wallet',
                        'component' => '/credits/wallets/index.vue',
                        'actions' => ['wallets' => '列表', 'wallet' => '详情', 'grant' => '人工发放', 'expire' => '过期处理'],
                    ],
                    [
                        'name' => '积分批次',
                        'route' => 'lots',
                        'mark' => 'CreditAdmin',
                        'icon' => 'squares-2x2',
                        'component' => '/credits/lots/index.vue',
                        'actions' => ['lots' => '批次列表', 'lot' => '批次详情'],
                    ],
                    [
                        'name' => '积分流水',
                        'route' => 'ledger',
                        'mark' => 'CreditAdmin',
                        'icon' => 'list-bullet',
                        'component' => '/credits/ledger/index.vue',
                        'actions' => ['ledger' => '流水列表'],
                    ],
                ],
            ],
            [
                'name' => '计量计费',
                'route' => '/metering',
                'icon' => 'chart-bar',
                'sort' => 13,
                'children' => [
                    [
                        'name' => 'AI 供应商',
                        'route' => 'providers',
                        'mark' => 'AiProvider',
                        'icon' => 'server',
                        'component' => '/metering/providers/index.vue',
                        'actions' => ['index' => '列表', 'store' => '新增', 'show' => '读取', 'update' => '更新', 'destroy' => '删除'],
                    ],
                    [
                        'name' => 'AI 模型',
                        'route' => 'models',
                        'mark' => 'AiModel',
                        'icon' => 'cpu-chip',
                        'component' => '/metering/models/index.vue',
                        'actions' => ['index' => '列表', 'store' => '新增', 'show' => '读取', 'update' => '更新', 'destroy' => '删除'],
                    ],
                    [
                        'name' => '模型成本价格',
                        'route' => 'model-pricing',
                        'mark' => 'ModelPricingVersion',
                        'icon' => 'currency-yen',
                        'component' => '/metering/modelPricing/index.vue',
                        'actions' => ['index' => '列表', 'store' => '新增', 'show' => '读取', 'update' => '更新', 'destroy' => '删除'],
                    ],
                    [
                        'name' => '积分换算规则',
                        'route' => 'pricing-rules',
                        'mark' => 'CreditPricingRule',
                        'icon' => 'calculator',
                        'component' => '/metering/pricingRules/index.vue',
                        'actions' => ['index' => '列表', 'store' => '新增', 'show' => '读取', 'update' => '更新', 'destroy' => '删除'],
                    ],
                    [
                        'name' => '预扣管理',
                        'route' => 'reservations',
                        'mark' => 'Reservation',
                        'icon' => 'lock-closed',
                        'component' => '/metering/reservations/index.vue',
                        'actions' => ['index' => '列表', 'show' => '读取', 'release' => '释放', 'expireScan' => '超时扫描'],
                    ],
                    [
                        'name' => '用量事件',
                        'route' => 'usage-events',
                        'mark' => 'UsageEvent',
                        'icon' => 'bolt',
                        'component' => '/metering/usageEvents/index.vue',
                        'actions' => ['index' => '列表', 'show' => '读取'],
                    ],
                    [
                        'name' => '结算记录',
                        'route' => 'settlements',
                        'mark' => 'Settlement',
                        'icon' => 'document-check',
                        'component' => '/metering/settlements/index.vue',
                        'actions' => ['index' => '列表', 'show' => '读取'],
                    ],
                ],
            ],
            [
                'name' => '交易管理',
                'route' => '/commerce',
                'icon' => 'shopping-cart',
                'sort' => 14,
                'children' => [
                    [
                        'name' => '积分商品',
                        'route' => 'packages',
                        'mark' => 'CreditPackage',
                        'icon' => 'gift',
                        'component' => '/commerce/packages/index.vue',
                        'actions' => ['index' => '列表', 'store' => '新增', 'show' => '读取', 'update' => '更新', 'destroy' => '删除'],
                    ],
                    [
                        'name' => '订单管理',
                        'route' => 'orders',
                        'mark' => 'Order',
                        'icon' => 'receipt-percent',
                        'component' => '/commerce/orders/index.vue',
                        'actions' => ['index' => '列表', 'show' => '读取'],
                    ],
                    [
                        'name' => '退款管理',
                        'route' => 'refunds',
                        'mark' => 'Refund',
                        'icon' => 'arrow-uturn-left',
                        'component' => '/commerce/refunds/index.vue',
                        'actions' => ['index' => '列表', 'show' => '读取', 'store' => '发起退款'],
                    ],
                ],
            ],
        ];

        $moduleMap = [
            '产品管理' => 'products',
            '租户管理' => 'tenants',
            '订阅计费' => 'billing',
            '积分管理' => 'credits',
            '计量计费' => 'metering',
            '交易管理' => 'commerce',
        ];

        $menus = [];

        foreach ($groups as $group) {
            $module = $moduleMap[$group['name']];
            $children = [];

            foreach ($group['children'] as $index => $page) {
                $actions = [];
                $sort = 1;

                foreach ($page['actions'] as $action => $label) {
                    $actions[] = [
                        'parent_id' => 0,
                        'permission_name' => $label,
                        'route' => '',
                        'icon' => '',
                        'module' => $module,
                        'permission_mark' => $page['mark'] . '@' . $action,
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
                    'permission_name' => $page['name'],
                    'route' => $page['route'],
                    'icon' => $page['icon'],
                    'module' => $module,
                    'permission_mark' => $page['mark'],
                    'component' => $page['component'],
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

            $menus[] = [
                'parent_id' => 0,
                'permission_name' => $group['name'],
                'route' => $group['route'],
                'icon' => $group['icon'],
                'module' => $module,
                'permission_mark' => '',
                'component' => '/web/layout/index.vue',
                'redirect' => null,
                'keepalive' => 1,
                'type' => 1,
                'hidden' => 1,
                'sort' => $group['sort'],
                'active_menu' => '',
                'creator_id' => 1,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => 0,
                'children' => $children,
            ];
        }

        return $menus;
    }
};
