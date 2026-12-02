# LSA 阶段 0：仓库审查与实施计划

> 审查对象：`D:/www/lsa`（CatchAdmin V5 基座）
> 审查日期：2026-11-23
> 审查依据：`docs/第一份：LSA 总体技术架构 V1.0.md`、`docs/第二份：LSA_数据库设计_V1.1.md`、`docs/第三份：LSA_API接口规范_V1.1.md`、`docs/第四份：LSA Cursor 开发任务书 V1.0.md`
> 本阶段结论：**仅完成审查，未编写任何 LSA 核心业务代码；除本报告外未新增/修改文件。**

---

## 1. 结论摘要

当前仓库是一个**已完成本地部署、可正常登录运行的 CatchAdmin V5 基座**，具备模块化加载、后台登录、RBAC、菜单、CRUD 代码生成、统一 JSON 响应、模块级迁移等基础能力，适合作为 LSA 的底座。

但与 LSA 设计存在 6 个**阻断性差异**，必须在阶段 1 之前确认：

1. Redis 服务未启动（6379 端口不通），而 Nonce 防重放、缓存锁、队列均依赖 Redis。
2. Queue 当前为 `sync`，无法支撑 Outbox/Webhook 重试。
3. 测试环境不可用：`phpunit`/`pest` 未安装，`php artisan test` 不存在，且未配置测试数据库。
4. 响应结构与 LSA API 规范不一致：CatchAdmin 为 `{code:int, message, data}`，规范要求 `{success, code:string, message, data, request_id}` 并配合真实 HTTP 状态码。
5. 数据模型约定冲突：CatchAdmin `CatchModel` 使用自增主键、Unix 秒时间戳（`$dateFormat='U'`）与 `SoftDeletes`；LSA 设计要求 ULID 标识、`DATETIME`（UTC）、账本不可删除。（已确认采用 `id + ulid` 双键适配）
6. 表名 `users` 已被 Laravel 默认迁移占用，与 LSA 设计中的 `users`（统一用户）存在命名冲突。

此外，`docker-compose.yml` 使用 PHP 8.2 + MySQL 5.7，与本地 PHP 8.5 / MySQL 8.0.29 及 Laravel 13（要求 PHP ≥ 8.3）不匹配，不可作为可复现部署基线。

---

## 2. 当前技术环境（实测）

| 项目 | 实测结果 | 来源 |
|---|---|---|
| PHP | 8.5.12 CLI（`D:\BtSoft\php\85\php.exe`） | `php -v` |
| PHP 扩展 | `pdo_mysql`、`redis`、`openssl`、`sodium`、`bcmath` 均已启用 | `php -m` |
| Composer | 2.9.5 | `composer --version` |
| Laravel | 13.43.0（`composer.json` 要求 `^13.0`） | `php artisan --version` |
| CatchAdmin | `catchadmin/core` 1.3.6、`catchadmin/plugin` 1.2.1、`plugin-hook` 0.1.3、`plugin-installer` 0.1.0；部署记录标注 v5.4.1 | `composer show --installed` |
| Vue | 3.5.32 | `web/package.json` |
| Element Plus | 2.13.7 | `web/package.json` |
| Vite | 8.0.5 | `web/package.json` |
| TypeScript | 6.0.2 | `web/package.json` |
| Pinia | 3.0.2 | `web/package.json` |
| TailwindCSS | 4.3.0 | `web/package.json` |
| vue-router | 5.0.4 | `web/package.json` |
| Node / Yarn | Node v24.11.1 / Yarn 1.22.22 | `node -v`、`yarn -v` |
| MySQL | 8.0.29（宝塔），库名 `lsa`，账号 `lsa`，当前 31 张表 | `php artisan db:show` |
| Redis 扩展 | 已安装 | `php -m` |
| Redis 服务 | **未运行**（`127.0.0.1:6379` 连接失败） | `Test-NetConnection` |
| Cache | `file` | `config/cache.php`、`php artisan about` |
| Queue | `.env` 为 `sync`；`config/queue.php` 默认 `database`，`jobs`/`failed_jobs` 表已存在 | `.env`、`config/queue.php` |
| Session | `file` | `.env` |
| 应用时区 | `Asia/Shanghai` | `config/app.php` |
| Locale | `zh-CN` | `config/app.php` |
| 运行环境 | `APP_ENV=local`、`APP_DEBUG=true` | `.env` |
| 默认 DB 连接 | `mysql` | `.env` |
| 前端 API 基址 | `http://127.0.0.1:8000/api/` | `web/.env` |
| 测试框架 | `pestphp/pest ^4.4`、`phpunit/phpunit ^12.5` 已声明，但**未安装到 `vendor/bin`** | `composer.json`、`vendor/bin` |
| 静态检查 | `pint`、`larastan` 已声明但未安装；`pint.json`、`phpstan.neon` 存在 | `vendor/bin`、根目录 |
| Docker | `docker-compose.yml` 使用 `jaguarjack/php82` + `mysql:5.7`，与项目要求不符 | `docker-compose.yml` |

> 说明：本地部署记录见根目录 `部署进度标记.md`（v5.4.1 / PHP 8.5.12 / MySQL 8.0.29 / 前后端已验证互通）。

---

## 3. 项目目录结构

```text
d:/www/lsa
├─ app/                      # Laravel 应用层（当前基本为空壳）
├─ bootstrap/app.php         # 只注册 web + console + health，未注册 api 路由
├─ config/                   # catch.php / auth.php / database.php / queue.php 等
├─ database/
│  ├─ migrations/            # Laravel 默认：users、cache、jobs、personal_access_tokens
│  └─ seeders/
├─ modules/                  # 后台业务后端（PascalCase）
│  ├─ Common/                # 公共控制器、导入权限、控制台命令
│  ├─ Develop/               # 模块管理、代码生成、Schema 设计
│  ├─ Permissions/           # 角色、权限/菜单、部门、岗位、Installer
│  ├─ System/                # 字典、配置、附件、短信、MCP、任务参数
│  └─ User/                  # 后台登录、用户、操作日志、登录日志
├─ routes/
│  ├─ web.php                # 仅欢迎页
│  ├─ console.php
│  └─ ai.php                 # MCP 路由 /ai/mcp（自定义路由示例）
├─ tests/
│  ├─ TestCase.php           # 空基类
│  ├─ Feature/ExampleTest.php
│  └─ Unit/ExampleTest.php
├─ web/                      # 后台前端（Vue 3 + Element Plus）
│  └─ src/
│     ├─ views/              # dashboard / permissions / system / user / develop
│     ├─ components/admin/、components/catchTable/
│     ├─ composables/curd/
│     ├─ support/            # request.ts、http.ts、helper.ts 等
│     └─ router/、stores/、i18n/、enum/
└─ docs/                     # 四份设计文档
```

现有数据表（31 张）：`admin_users`、`users`、`permissions`、`roles`、`role_has_permissions`、`user_has_roles`、`departments`、`positions`、`role_has_departments`、`user_has_jobs`、`jobs`、`log_login`、`log_operate`、`system_config`、`system_dictionary`、`system_dictionary_values`、`system_attachments`、`system_attachment_category`、`system_sms_code`、`system_sms_template`、`system_mcp_tokens`、`schemas`、`schema_files`、`personal_access_tokens`、`sessions`、`cache`、`cache_locks`、`job_batches`、`failed_jobs`、`password_reset_tokens`、`migrations`。

---

## 4. 现有基础能力（可直接复用）

### 4.1 模块化加载与路由

- `config/catch.php`：`catch.module.autoload=true`，`catch.module.default=['develop','user','common']`，模块根目录 `modules/`，命名空间 `Modules\`。
- 模块以 `modules/{Module}/Providers/{Module}ServiceProvider.php` 注册；路由文件固定为 `modules/{Module}/routes/route.php`。
- **关键行为**：所有模块路由统一挂载到 `config('catch.route.prefix')='api'`，并强制应用 `AuthMiddleware`（后台 Sanctum 登录）与 `JsonResponseMiddleware`。
- 实现位置：`vendor/catchadmin/core/src/Providers/CatchAdminServiceProvider.php` 的 `registerModuleRoutes()`，以及 `vendor/catchadmin/core/src/Providers/CatchModuleServiceProvider.php` 的 `loadModuleRoute()`。

> 影响：LSA 产品接入 API（`/api/v1`，HMAC 认证）**不能**直接写在模块 `routes/route.php`，否则会被后台登录中间件拦截，必须单独注册路由组。

### 4.2 登录与令牌

- `config/auth.php`：
  - `web` guard：session + `users` provider（Laravel 默认 `App\Models\User`）。
  - `admin` guard：`sanctum` + `admin_users` provider（`Modules\User\Models\User`）。
- 登录令牌：`Modules\User\Services\Auth` 中 `$user->createToken('token', expiresAt: config('sanctum...'))`，使用 `personal_access_tokens` 表。
- 超管：`config/catch.php` 中 `super_admin=1`。

### 4.3 RBAC 与菜单

- 表：`roles`、`permissions`、`user_has_roles`、`role_has_permissions`、`departments`、`positions`、`user_has_jobs`、`role_has_departments`。
- `Modules\Permissions\Middlewares\PermissionGate`：GET 请求默认放行（`catch.request_allowed=true`），非 GET 通过 `$user->can()` 校验。
- `permissions` 表同时承载**菜单 + 权限点**（`permission_name/route/component/permission_mark/type/hidden/sort/...`），前端据此生成动态路由。
- 菜单导入：`modules/Permissions/database/seeder/PermissionsMenusSeeder.php` + `Modules\Common\Support\ImportPermissions`。
- 后台菜单命令：`php artisan catch:make:menu {Module} {controller} {menuName}`。

### 4.4 统一响应

- `Catch\Support\ResponseBuilder`：`success()/fail()/paginate()` 输出 `{code, message, data}`，`code` 为整数（`Catch\Enums\Code`）。
- `Catch\Listeners\RequestHandledListener`：对后台请求自动把普通数组响应包装为 `code + message + data`（仅 `isRequestFromDashboard()` 时生效）。
- `Catch\Middleware\JsonResponseMiddleware`：强制 JSON 输出、追加下载响应头。

> 与 LSA 规范差异明显，需要独立的 API 响应层（见第 6 节）。

### 4.5 迁移与安装机制

- 模块迁移目录：`modules/{Module}/database/migrations`；种子目录：`modules/{Module}/database/seeder`。
- 命令：`php artisan catch:migrate {module}`、`catch:migrate:fresh`、`catch:migrate:rollback`。
- 模块安装器：`Modules\{Module}\Installer` 继承 `Catch\Support\Module\Installer`，自动执行 `migrate()` + `seed()` + 菜单导入。
- 根级迁移保留 Laravel 默认表（`users`、`cache`、`jobs`、`personal_access_tokens`）。

### 4.6 后台 CRUD 与代码生成

- 基类：`Catch\Base\CatchController`、`Catch\Base\CatchModel`。
- 前端：`catch-table`、`web/src/composables/curd`、`components/admin`（自动导入）。
- 代码生成模块：`Develop`（module / schema / generate），可按 SQL 或表结构生成 CURD 脚手架。
- 导出/导入：`Modules\User\Export`、`Modules\User\Import` 提供现有实现范式。

### 4.7 其他可复用能力

| 能力 | 位置 | 说明 |
|---|---|---|
| 操作日志 | `log_operate`、`LogOperate` 模型 | 请求级操作记录，可作为审计参考，但不满足不可变审计要求 |
| 登录日志 | `log_login`、`LogLogin` 模型 | 可复用于后台登录审计 |
| 系统配置 | `system_config`、`Modules\System\Models\...` | 可承载 LSA 运营参数（需版本/审计扩展） |
| 字典 | `system_dictionary(_values)` | 可用于下拉枚举展示 |
| 附件 | `system_attachments` | 可复用于产品/凭证附件场景 |
| MCP | `routes/ai.php` + `Modules\System\Mcp` | 展示了"独立路由不经过模块统一前缀"的可行写法 |
| 定时任务参数 | `modules/System/config/task.php` | 仅超时/重试参数，**尚未接入全局 Scheduler** |

---

## 5. 与 LSA 设计的差异

| 编号 | 维度 | LSA 设计 | 当前仓库 | 严重度 | 处理建议 |
|---|---|---|---|---|---|
| D1 | 产品认证 | HMAC-SHA256，`X-LSA-Key-Id/Timestamp/Nonce/Signature`，Nonce 防重放 | 仅有后台 Sanctum 登录，无 HMAC 体系 | 高 | 新增 HMAC 中间件 + `product_credentials` + Redis Nonce |
| D2 | API 响应 | `{success, code:string, message, data, request_id}` + 真实 HTTP 状态码 | `{code:int, message, data}`，业务异常常以 200 返回 | 高 | 新建独立 API 响应类与异常处理器，不复用后台响应链 |
| D3 | 主键 | 核心表 ULID `CHAR(26)` | `CatchModel` 默认自增 `id` | 高 | **已确认**：`id` 自增主键 + `ulid CHAR(26)` 唯一列；业务表关联列存 ULID，模型 `ownerKey='ulid'`；对外只暴露 ULID |
| D4 | 时间 | 数据库存 UTC，接口 ISO 8601 | `CatchModel` `$dateFormat='U'`（Unix 秒）+ 应用时区 `Asia/Shanghai` | 高 | **已确认**：LSA 新表 `DATETIME` 存 UTC；`config/app.php` 时区改 `UTC`；API 输出 ISO 8601；后台 Unix 表不动 |
| D5 | 软删除 | 仅主数据可软删；账本/结算/用量/审计不可删除 | `CatchModel` 全局 `SoftDeletes`（`deleted_at` 为整数） | 高 | **已确认**：仅主数据软删；账务/审计模型禁用 `SoftDeletes`，模型层禁止 update/delete |
| D6 | 租户隔离 | 所有查询/写入必须校验 `tenant_id + product_id` | 无租户概念，仅有后台数据范围（DataRange） | 高 | 在 Service/Repository 层强制注入并校验归属 |
| D7 | 队列 | Redis/数据库队列 + Outbox + 重试 | `QUEUE_CONNECTION=sync` | 高 | 启动 Redis 或切 database 队列，配置 worker/supervisor |
| D8 | 缓存/锁 | Redis（Nonce、并发锁） | `file` 缓存；Redis 未运行 | 高 | 安装并启动 Redis，缓存与锁切 Redis |
| D9 | 表名 `users` | LSA 统一用户（username/email/phone/status…） | Laravel 默认 `users`（当前 0 条数据、模型未被业务使用） | 高 | **已确认**：改造现有 `users` 表，补 `ulid/username/phone/status/last_login_at`，保留 `id` 自增 |
| D10 | 状态字段 | 各业务自定义状态（含 `ACTIVE/ROTATING/REVOKED` 字符串） | `status` 宏固定 `1=正常 2=禁用` | 中 | LSA 表按设计定义状态，不使用 `status()` 宏 |
| D11 | 金额/积分 | 积分 BIGINT、金额 BIGINT 最小单位、价格 DECIMAL(20,10) | 无相关基建，`bcmath` 可用 | 中 | 统一金额/积分计算类，禁用 float/double |
| D12 | 审计 | `audit_logs` 不可变，记录前后值与原因 | `log_operate` 为请求日志，可修改 | 中 | 新增 `audit_logs` 表与写入服务，后台敏感操作强制落审计 |
| D13 | 定时任务 | 过期、到期、超时、补扣、Outbox、Webhook、对账 | 未注册 Scheduler | 中 | 阶段 1 注册 `Schedule`，阶段 5+ 逐步接入 |
| D14 | 测试 | 认证/隔离/钱包/预扣/结算/订单/Webhook 自动化测试 | `php artisan test` 不可用，仅示例测试 | 高 | 安装 dev 依赖，建独立测试库，先建账务测试基座 |
| D15 | Docker | 可作为部署基线 | PHP 8.2 / MySQL 5.7，与 Laravel 13 不兼容 | 中 | **已确认**：以宝塔（PHP 8.5 + MySQL 8.0 + Nginx）为唯一基线，`docker-compose.yml` 标记废弃 |
| D16 | 产品 API 路由 | `/api/v1` 独立认证 | 模块路由统一 `/api` + 后台登录中间件 | 高 | **已确认**：独立 `routes/api_v1.php` + HMAC 中间件组，不写入模块 `routes/route.php` |
| D17 | Secret 存储 | 设计建议 KMS/应用密钥加密，`secret_encrypted` + 指纹 | 无实现 | 中 | **已确认**：V1 用 Laravel `Crypt`（APP_KEY）加密 + `secret_fingerprint`，禁止日志输出 |
| D18 | 环境隔离 | test/live 凭证与数据空间隔离 | 单库单环境 | 中 | **已确认**：同库按 `environment` 隔离，中间件 + 数据层双重校验 |

### 5.1 设计文档内部冲突（需裁决）

| 编号 | 冲突点 | 文档 A | 文档 B | 建议 |
|---|---|---|---|---|
| C1 | 凭证 Header | 任务书：`X-LSA-Key` | API 规范：`X-LSA-Key-Id` | 以 API 规范 V1.1 为准（任务书第十二章明确以规范为准） |
| C2 | 签名原文 | 任务书：Method/Path/Timestamp/Nonce/BodyHash | API 规范：Method/Path/QueryString/Timestamp/Nonce/BodyHash | 以 API 规范为准（包含 query string） |
| C3 | 时间格式 | 数据库设计：DB 存 UTC | 现状应用时区 `Asia/Shanghai` | DB 存 UTC，API 输出 ISO 8601，展示层转时区 |
| C4 | 认证头 | 任务书出现 `X-LSA-Key` 与 `X-LSA-Signature` 两种表述 | 规范统一为 `X-LSA-Key-Id` + `X-LSA-Signature` | 统一按规范 |

---

## 6. 需要新增的功能与建议模块结构

### 6.1 建议后端模块划分（40 张核心表映射）

| 模块 | 覆盖表 | 主要职责 |
|---|---|---|
| `Products` | products、product_credentials、product_settings | 产品注册、凭证生命周期、产品配置、Webhook 配置入口 |
| `Tenants` | tenants、tenant_members、product_tenants、product_user_mappings | 商业化租户、成员、产品租户/用户映射 |
| `Billing` | plans、plan_products、plan_prices、entitlements、plan_entitlements、subscriptions、subscription_entitlements、plan_credit_grants | 套餐、价格、权益、订阅与积分发放规则 |
| `Credits` | wallet_groups、wallets、credit_lots、credit_ledger_entries、credit_reservation_allocations、credit_reservation_topups | 钱包、批次、FEFO、账本、预扣分配与补扣 |
| `Metering` | ai_providers、ai_models、model_pricing_versions、credit_pricing_rules、credit_reservations、usage_events、settlements、settlement_items | 模型价格、计价规则、预扣、用量、统一结算 |
| `Commerce` | orders、order_items、credit_packages、payment_transactions、refunds | 订单、支付抽象、退款 |
| `Webhooks` | outbox_events、webhook_endpoints、webhook_deliveries | Outbox、事件投递、签名、重试 |
| `Platform`（或并入 `System`） | audit_logs、system_configs | 审计、运营参数（版本化） |

> 新增模块会被 `catch.module.autoload` 自动加载，但 LSA 产品 API 需单独路由组（见 D16）。

### 6.2 核心新增能力

1. HMAC 产品认证中间件（key 校验、产品启用、凭证有效期、时间戳窗口、Nonce 防重放、签名恒时比较、product_id 注入）。
2. LSA API 响应层与异常处理（字符串错误码、`request_id`、HTTP 状态码语义、422 参数校验结构）。
3. LSA 模型基类（ULID、DATETIME、无软删账务模型、金额/积分 cast）。
4. 钱包与账本领域服务（事务、行锁、FEFO、守恒校验、幂等键）。
5. Reservation/结算领域服务（预扣、补扣、释放、快照）。
6. 计价服务（价格版本、积分规则版本、定点数计算、舍入规则）。
7. Outbox/Webhook（事件生成、签名、重试、投递日志）。
8. 审计服务（前后值、原因、操作人）。
9. 定时任务（批次过期、订阅到期、Reservation 超时、待补扣、Outbox、Webhook 重试、账务核对）。
10. 后台页面（产品、租户、套餐、订阅、积分、用量结算、订单退款、Webhook、工作台）。

### 6.3 建议前端目录

```text
web/src/views/
├─ products/        # 产品列表/详情/凭证/接入配置
├─ tenants/         # 租户、映射
├─ billing/         # 套餐、权益、订阅
├─ credits/         # 钱包、批次、流水、补偿
├─ metering/        # 预扣、用量、结算、价格规则
├─ commerce/        # 订单、支付、退款
├─ webhooks/        # 端点、投递记录
└─ dashboard/       # 工作台统计（扩展现有 dashboard）
```

---

## 7. 数据库设计适配建议

1. **主键（已确认）**：LSA 表统一 `id BIGINT UNSIGNED AUTO_INCREMENT` 主键 + `ulid CHAR(26)` 唯一列；业务表关联列（如 `wallet_id`、`tenant_id`）存 ULID，模型关系使用 `ownerKey='ulid'`；产品 API 只暴露 ULID。模型基类需自动生成 `ulid`（`Str::ulid()`）并保证唯一索引。
2. **`users` 表（已确认）**：改造现有 `users` 表（当前 0 条数据、`App\Models\User` 未被业务使用），保留 `id` 自增、新增 `ulid` 唯一列，补齐 `username/phone/status/last_login_at`；`admin_users` 继续作为后台管理员表，二者不混用。
3. **时间（已确认）**：LSA 新表统一 `DATETIME`（UTC 存储），API 输出 ISO 8601；`config/app.php` 时区改为 `UTC`；现有 CatchAdmin 表保持 Unix 秒不动，前端已按浏览器本地时区显示，不受影响。
4. **软删除**：仅 `products/plans/entitlements` 等主数据使用 `deleted_at`；`credit_ledger_entries`、`settlements`、`settlement_items`、`usage_events`、`payment_transactions`、`refunds`、`audit_logs`、`outbox_events` 禁止软删与物理删除。
5. **状态字段**：按设计定义枚举（TINYINT 或规范中的字符串状态），不要使用 CatchAdmin 的 `status()` 宏（固定 1/2 语义）。
6. **精度**：积分/Token/数量 `BIGINT`；金额 `BIGINT`（最小货币单位）；模型价格 `DECIMAL(20,10)`；秒数 `DECIMAL(16,4)`；PHP 使用 `bcmath`，禁止 float/double。
7. **索引与约束**：落实设计 13.7 的幂等唯一索引（如 `product_id + tenant_id + request_id`、`product_id + tenant_id + external_event_id`、`settlements.reservation_id` 唯一、`webhook_endpoints + event_id` 等）。`users`/`tenants`/`products` 等编码字段加唯一索引。
8. **外键策略**：主数据可建外键（`RESTRICT`）；高频账务表（账本、用量、投递）建议只建必要外键或依赖服务层校验，避免写入放大与迁移顺序问题。
9. **库前缀**：`DB_PREFIX` 为空，LSA 表可直接使用设计表名；除 `users` 外未发现与现有表冲突。
10. **字符集/引擎**：沿用现有 `utf8mb4_unicode_ci` + InnoDB；MySQL 8.0.29 支持 CHECK 约束与 JSON。
11. **环境隔离**：`product_credentials.environment` 必须参与验签与数据访问判断；测试凭证不得访问生产数据（需在中间件与数据层双重限制）。

---

## 8. 关键技术风险

| 风险 | 说明 | 影响 | 建议 |
|---|---|---|---|
| R1 Redis 不可用 | 6379 未监听 | Nonce 防重放、缓存锁、队列、限流全部不可用 | 阶段 1 前安装并启动 Redis；或先用 database 缓存/队列过渡（不推荐用于防重放） |
| R2 Queue=sync | Webhook/Outbox 将在请求内同步执行 | 超时、无法重试、事务边界混乱 | 切 Redis/database 队列 + worker（supervisor） |
| R3 测试体系缺失 | `artisan test` 不存在；无测试库 | 账务正确性无法自动验证，违反 DoD | `composer install`（含 dev）+ 独立 `lsa_testing` 库 + RefreshDatabase |
| R4 响应结构不一致 | 后台响应与产品 API 规范不同 | 产品接入不兼容 | 独立 API 响应层，禁止复用后台 Listener |
| R5 路由中间件误挂 | 模块路由统一套后台登录 | 产品 API 401 | 独立 `/api/v1` 路由组与中间件 |
| R6 ULID/时间/软删冲突 | 与 `CatchModel` 默认行为冲突 | 模型行为异常、后台列表错乱 | 新建 LSA 模型基类，核心账务表不用 `CatchModel` |
| R7 `users` 表冲突 | 默认表已被占用 | 迁移失败/语义混乱 | 先确认方案再建迁移 |
| R8 Docker 过时 | PHP 8.2/MySQL 5.7 | 无法复现部署 | 更新 compose 或明确本地基线 |
| R9 审计不足 | `log_operate` 可修改 | 敏感操作无法追责 | 新增不可变 `audit_logs` |
| R10 并发正确性 | 无现成锁/事务范式 | 超扣、重复结算 | 固定锁顺序（wallet→lots）+ 事务 + 并发测试 |
| R11 时区语义 | 设计 UTC vs 现状上海 | 有效期左闭右开判断偏差 | 统一 UTC 存储，边界转换集中处理 |
| R12 版本组合较新 | PHP 8.5 + Laravel 13 + CatchAdmin 1.3.6 | 第三方兼容/升级风险 | 不升级框架；每阶段回归；锁定 composer.lock |
| R13 静态检查缺失 | pint/phpstan 未安装 | 代码规范与类型问题后置暴露 | 阶段 1 补装 dev 依赖并接入 `composer check` |
| R14 密钥管理 | 无 KMS | Secret 加密依赖 APP_KEY | 使用 Laravel Crypt，禁止日志输出，规划后续密钥轮换 |

---

## 9. 分阶段实施计划（对应任务书阶段 1–10）

| 阶段 | 目标 | 主要落点 | 关键验收 |
|---|---|---|---|
| 1 工程骨架与基础设施 | 补齐 LSA 底座 | 安装 dev 依赖；Redis/Queue/缓存；`routes/api_v1.php`；API 响应与异常；LSA 模型基类；Scheduler；测试库与测试基座 | 连接验证、队列消费验证、响应格式单测、账务测试基座可跑 |
| 2 产品管理与 HMAC | 产品可安全接入 | `Products` 模块；`product_credentials`；HMAC 中间件；Nonce（Redis）；认证日志 | 正确/错误签名、过期时间戳、重复 Nonce、禁用凭证、跨产品冒用全部覆盖 |
| 3 租户与身份映射 | 建立商业化身份 | `Tenants` 模块；映射唯一性；身份解析服务；隔离校验 | 越权/重复绑定/客户端伪造 tenant_id 均被拒 |
| 4 套餐订阅权益 | 商业化套餐体系 | `Billing` 模块；订阅状态机；权益快照与查询 API | 套餐调整不影响历史；到期权益失效 |
| 5 钱包批次账本 | 独立积分账户 | `Credits` 模块；FEFO；流水；过期；人工补偿 | 余额=批次汇总；无负余额；并发不超扣 |
| 6 Reservation 预扣 | 调用前冻结 | `Metering` 预扣子域；事务与锁；超时扫描 | 重复创建不重复冻结；释放幂等 |
| 7 Usage 计价结算 | 计费闭环 | 价格版本、积分规则、Usage 幂等、结算快照、补扣 | 任务书 14.4 全部场景通过 |
| 8 订单支付退款 | 交易能力 | `Commerce` 模块；支付抽象与回调幂等；退款补偿 | 重复回调不重复入账；退款不改历史流水 |
| 9 Webhook 与后台 | 运营与通知 | `Webhooks` 模块；Outbox；投递重试；后台菜单与 CRUD；审计 | 投递失败不影响账务；可重试；审计完整 |
| 10 联调与交付 | 可上线 | 全流程联调、并发测试、安全审计、文档与示例 | 一致性报告、安全报告、接入文档 |

> 阶段 1 是唯一可以并行"补基建"的阶段；阶段 2 起必须严格串行，每阶段完成后停机等确认。

---

## 10. 已确认决策（2026-11-25）

| # | 问题 | 确认结论 |
|---|---|---|
| 1 | `users` 表方案 | 改造现有 `users` 表（当前 0 条数据、模型未使用），补齐 LSA 字段 |
| 2 | 主键方案 | `id` 自增主键 + `ulid CHAR(26)` 唯一列；业务表关联列存 ULID，对外只暴露 ULID |
| 3 | 时间存储 | LSA 新表 `DATETIME` 存 UTC；`config/app.php` 时区改 `UTC`；API 输出 ISO 8601 |
| 4 | 软删除范围 | 仅主数据软删；账本/结算/用量/支付/审计/Outbox 禁止软删与物理删除 |
| 5 | Redis 与队列 | 安装并启动 Redis；cache/session/queue 全部切 Redis；supervisor 跑 `queue:work` |
| 6 | 测试数据库 | 独立 MySQL 库 `lsa_testing`，`RefreshDatabase` 隔离 |
| 7 | 响应结构 | 产品 API 严格按规范（`success/code:string/message/data/request_id` + 真实 HTTP 状态码）；后台保持 CatchAdmin 结构 |
| 8 | 文档冲突裁决 | 以 API 规范 V1.1 为准：`X-LSA-Key-Id`；签名原文包含 Query String；时间 ISO 8601 UTC |
| 9 | Secret 加密 | Laravel `Crypt`（APP_KEY，AES-256-GCM）+ `secret_fingerprint`，禁止日志输出 |
| 10 | 产品 API 路由 | 独立 `routes/api_v1.php`，前缀 `/api/v1`，HMAC 专用中间件组 |
| 11 | 模块划分 | 接受 8 模块：Products、Tenants、Billing、Credits、Metering、Commerce、Webhooks、Platform |
| 12 | 部署基线 | 以宝塔环境（PHP 8.5 + MySQL 8.0 + Nginx）为唯一基线，不维护 Docker |
| 13 | 后台范围 | 按任务书第十一章菜单范围，账本/审计只读 + 敏感操作按钮 |
| 14 | 依赖策略 | 零运行时新增依赖；补装 dev 依赖（pest/phpunit/pint/phpstan） |
| 15 | 测试/生产隔离 | 同库按 `product_credentials.environment` 隔离，中间件 + 数据层双重校验 |

---

## 11. 本阶段完成情况

- 已实测并记录 PHP/Laravel/CatchAdmin/Vue/MySQL/Redis/Queue/Docker/目录结构/迁移/RBAC/API 认证/响应结构/代码规范/测试环境。
- 已完成与 LSA 四份文档的差异分析、复用清单、新增清单、数据库适配建议、风险清单、阶段计划。
- 已逐项确认 15 个待定问题，结论见第 10 节。
- 未修改任何现有业务代码；未新增迁移；未改动配置；未安装依赖。
- 下一步：等待上述 15 个问题确认后，再进入阶段 1。
