# LSA — License & Subscription Administration

面向 AI / SaaS 产品的**授权、订阅与积分计费平台**。基于 Laravel 13 + Vue 3 + CatchAdmin V5 构建的模块化单体应用，提供产品接入、多租户、套餐订阅、积分钱包、用量计量、预扣结算、订单支付、Webhook 事件与后台运营能力。

<p align="left">
    <img src="https://img.shields.io/badge/PHP-8.3%2B-777bb4?style=flat-square&logo=php&logoColor=white" alt="PHP">
    <img src="https://img.shields.io/badge/Laravel-13-ff2d20?style=flat-square&logo=laravel&logoColor=white" alt="Laravel">
    <img src="https://img.shields.io/badge/Vue-3.5-42b883?style=flat-square&logo=vuedotjs&logoColor=white" alt="Vue">
    <img src="https://img.shields.io/badge/Element%20Plus-2.11-409eff?style=flat-square&logo=elementplus&logoColor=white" alt="Element Plus">
    <img src="https://img.shields.io/badge/MySQL-8.0%2B-4479a1?style=flat-square&logo=mysql&logoColor=white" alt="MySQL">
    <img src="https://img.shields.io/badge/Redis-5.0%2B-dc382d?style=flat-square&logo=redis&logoColor=white" alt="Redis">
    <img src="https://img.shields.io/badge/License-Apache%202.0-blue?style=flat-square" alt="License">
</p>

---

## 目录

- [项目简介](#项目简介)
- [核心特性](#核心特性)
- [技术栈](#技术栈)
- [模块划分](#模块划分)
- [核心设计](#核心设计)
- [快速开始](#快速开始)
- [本地开发](#本地开发)
- [配置说明](#配置说明)
- [产品 API](#产品-api)
- [Webhook](#webhook)
- [后台管理](#后台管理)
- [测试](#测试)
- [目录结构](#目录结构)
- [文档](#文档)
- [部署](#部署)
- [安全](#安全)
- [路线图](#路线图)
- [贡献](#贡献)
- [开源协议与致谢](#开源协议与致谢)

---

## 项目简介

LSA（License & Subscription Administration）用于解决 AI / SaaS 产品商业化过程中的通用问题：

- 一个平台管理**多个产品**，每个产品拥有独立的租户、套餐、定价和数据；
- 为每个产品签发**接入凭证**，通过 HMAC 签名安全调用平台 API；
- 支持**订阅制**与**积分制**两种商业模式，可组合使用；
- 按 Token / 调用次数 / 自定义单位进行**用量计量与积分结算**；
- 提供**预扣（冻结）→ 用量上报 → 结算**的完整链路，支持超时、超额补扣与异常核查；
- 支持充值订单、支付回调、退款，以及 **Webhook 事件推送**；
- 后台提供运营统计、审计日志与待补扣管理等能力。

## 核心特性

| 领域 | 能力 |
| --- | --- |
| 产品与凭证 | 产品管理、Key ID / Secret 签发、吊销、过期、密钥轮换（密钥加密存储，仅展示一次） |
| API 认证 | HMAC-SHA256 签名、±300s 时间戳窗口、Redis Nonce 防重放、统一错误码 |
| 多租户 | 租户开通、外部租户映射、外部用户映射、跨产品隔离 |
| 订阅计费 | 套餐、价格、计费周期、权益（Entitlement）、订阅/续费/取消/到期、订阅赠送积分 |
| 积分钱包 | 钱包、积分批次、有效期、FEFO 消费、冻结余额、不可变账本 |
| 用量计量 | 供应商/模型、模型成本价格、积分换算规则（版本化）、用量事件幂等上报 |
| 预扣结算 | 积分预扣、补扣、释放、结算、超时标记、超额处理、待补扣查询 |
| 订单支付 | 积分商品、充值/订阅订单、支付发起、支付回调、履约、退款与积分回收 |
| 事件与集成 | Outbox 事件、Webhook 签名投递、指数退避重试、人工重试、投递日志 |
| 后台运营 | 运营统计、审计日志、Webhook 配置、Outbox / 投递查询、待补扣管理 |
| 工程质量 | 84 个自动化测试、账务一致性检查命令、Pint 代码规范 |

## 技术栈

| 分类 | 技术 |
| --- | --- |
| 后端 | PHP 8.3+、Laravel 13、CatchAdmin V5 |
| 前端 | Vue 3.5、TypeScript、Element Plus 2.11、TailwindCSS、Vite 8、Pinia 3 |
| 数据库 | MySQL 8.0+ |
| 缓存 / 队列 | Redis 5.0+（cache、session、queue、Nonce） |
| 测试与规范 | PHPUnit / Pest、Laravel Pint |

## 模块划分

```text
modules/
├─ Products     产品与产品凭证（HMAC 认证）
├─ Tenants      租户、外部租户/用户映射
├─ Billing      套餐、价格、权益、订阅
├─ Credits      钱包、积分批次、不可变流水、发放/消费/过期
├─ Metering     供应商与模型、成本价格、积分规则、预扣、用量、结算、补扣
├─ Commerce     积分商品、订单、支付、退款
├─ Platform     Outbox、Webhook 端点/投递、审计日志、运营统计
└─ Common       公共能力（如服务器信息）
```

同时保留 CatchAdmin 内置模块：`Permissions`（权限）、`System`（系统）、`User`（用户）、`Develop`（开发工具）。

## 核心设计

- **模块化单体**：按业务域拆分 `modules/`，模块内自带迁移、路由、控制器、服务；后台前端位于 `web/`。
- **对外标识**：数据库内部使用自增 `id`，对外统一使用 `ulid CHAR(26)`，关联列存 ULID。
- **时间存储**：LSA 业务表统一使用 `DATETIME` 存储 UTC 时间。
- **账务只追加**：积分批次与账本流水不修改历史；余额由批次与流水推导。
- **事务与锁**：发放、消费、预扣、结算均在事务内对钱包/批次加锁，保证并发安全。
- **幂等优先**：预扣按 `request_id`、用量按 `event_seq`、订单按 `Idempotency-Key`、支付回调按支付单状态去重。
- **可靠事件**：业务数据与 Outbox 事件在同一事务写入；Webhook 异步投递，失败不影响已完成账务。
- **状态约定**：`1 = Enabled`，`2 = Disabled`。

## 快速开始

### 环境要求

- PHP 8.3+（扩展：`pdo_mysql`、`mbstring`、`openssl`、`redis`、`bcmath`、`intl`、`dom`、`fileinfo`）
- MySQL 8.0+
- Redis 5.0+
- Composer 2.x
- Node.js 20+、Yarn（仅后台前端开发需要）

### 安装步骤

```bash
# 1. 安装依赖
composer install

# 2. 初始化环境
cp .env.example .env
php artisan key:generate
```

编辑 `.env`：

```dotenv
APP_URL=http://127.0.0.1:8000
APP_TIMEZONE=UTC

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=lsa
DB_USERNAME=lsa
DB_PASSWORD=your_password

REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=null

CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
```

```bash
# 3. 数据库初始化
php artisan migrate
php artisan catch:install            # 首次安装 CatchAdmin
php artisan catch:module:install --all

# 4. 执行各业务模块迁移
php artisan catch:migrate Products
php artisan catch:migrate Tenants
php artisan catch:migrate Billing
php artisan catch:migrate Credits
php artisan catch:migrate Metering
php artisan catch:migrate Commerce
php artisan catch:migrate Platform

# 5. 导入「平台运营」后台菜单（幂等）
php artisan catch:db:seed Platform

# 6. 构建后台前端
cd web
yarn install
yarn build
```

### 启动

```bash
# 同时启动后端与前端开发服务器
composer run dev
```

| 服务 | 地址 |
| --- | --- |
| 后台前端 | http://127.0.0.1:10086 |
| 后端 API | http://127.0.0.1:8000 |
| 健康检查 | http://127.0.0.1:8000/up |

管理员账号由 CatchAdmin 安装流程创建；首次登录后请在「权限管理」中为角色分配所需菜单权限。

## 本地开发

```bash
composer run dev                 # Vite + php artisan serve
php artisan schedule:work        # 定时任务（Outbox 投递、积分过期）
php artisan queue:work           # 如需异步队列
php artisan test                 # 全量测试
./vendor/bin/pint                # 代码格式化
```

常用运维命令：

```bash
php artisan lsa:outbox:dispatch --limit=100   # 手动投递 Outbox 事件
php artisan lsa:consistency:check             # 账务一致性检查（异常返回非 0）
```

## 配置说明

| 环境变量 | 默认值 | 说明 |
| --- | --- | --- |
| `APP_TIMEZONE` | `UTC` | 建议保持 UTC |
| `LSA_PAYMENT_SANDBOX_SECRET` | `lsa-sandbox-secret` | 沙箱支付回调密钥，**生产必须显式配置** |
| `LSA_WEBHOOK_MAX_ATTEMPTS` | `5` | Webhook 最大投递次数 |
| `LSA_WEBHOOK_TIMEOUT_SECONDS` | `10` | Webhook 单次请求超时 |

## 产品 API

- Base URL：`{APP_URL}/api/v1`
- 认证：HMAC-SHA256
- 响应结构：

```json
{
  "success": true,
  "code": "OK",
  "message": "success",
  "data": {},
  "request_id": "01HZX..."
}
```

签名原文（`\n` 连接）：

```text
HTTP_METHOD
REQUEST_PATH
CANONICAL_QUERY_STRING
TIMESTAMP
NONCE
SHA256_HEX(RAW_BODY)
```

请求头：`Authorization: LSA-HMAC`、`X-LSA-Key-Id`、`X-LSA-Timestamp`、`X-LSA-Nonce`、`X-LSA-Signature`。

主要接口：

| 方法 | 路径 | 说明 |
| --- | --- | --- |
| POST | `/tenants` | 开通租户（幂等） |
| POST | `/identity/user-mappings` | 外部用户映射 |
| GET | `/tenants/{tenant}/wallet` | 查询钱包 |
| POST | `/subscriptions` | 订阅套餐 |
| POST | `/credits/reservations` | 创建预扣 |
| POST | `/credits/reservations/{id}/top-up` | 补扣 |
| POST | `/credits/reservations/{id}/settle` | 结算 |
| POST | `/usage/events` | 用量上报 |
| POST | `/orders` | 创建订单 |
| POST | `/orders/{id}/payment` | 发起支付 |
| POST | `/payments/callbacks/{provider}` | 支付回调（公开） |

完整字段与错误码见 [LSA API 接口规范](docs/第三份：LSA_API接口规范_V1.1.md)，接入示例见 [PHP 客户端示例](docs/implementation/examples/lsa-client.php)。

## Webhook

支持事件：

`subscription.created`、`subscription.updated`、`subscription.expired`、`subscription.canceled`、`entitlement.updated`、`wallet.credited`、`wallet.adjusted`、`credit.reservation.expired`、`credit.settled`、`order.paid`、`order.refunded`。

请求头：

```text
X-LSA-Event-Id:   事件 ULID（接收方按此幂等）
X-LSA-Timestamp:  Unix 秒
X-LSA-Signature:  HMAC-SHA256(secret, timestamp + "." + SHA256_HEX(rawBody))
```

- 2xx 视为成功；失败按 `60s × 2^(n-1)` 指数退避，上限 3600s，默认最多 5 次。
- Webhook 失败不影响账务；可在后台「Webhook 投递日志」人工重试。

## 后台管理

「平台运营」目录包含：

- **Webhook 配置**：端点 CRUD、事件订阅、密钥轮换
- **Webhook 投递日志**：投递结果、失败重试
- **Outbox 事件**：事件与投递状态查询
- **审计日志**：敏感操作审计与筛选
- **运营统计**：产品、租户、钱包、订单、积分、Webhook 概览
- **待补扣管理**：超额预扣单与实时试算

产品、租户、订阅、积分、定价、订单、退款等模块已提供后端接口与后台接口，对应的后台 Vue 页面将在后续版本补充。

## 测试

```bash
php artisan test
```

当前测试结果：**84 个测试 / 482 条断言全部通过**，覆盖：

- HMAC 签名、时间戳、Nonce 防重放、凭证状态
- 租户开通、用户映射、跨产品隔离
- 订阅、续费、取消、权益
- 积分发放、FEFO 消费、过期、并发保护
- 预扣、释放、超时标记
- 用量上报、超额、补扣、结算、幂等
- 下单、支付回调、退款
- Outbox 事件、Webhook 签名投递、退避重试、审计
- 端到端全流程、账务一致性与异常检测

> PHP 8.5 环境下会出现 `PDO::MYSQL_ATTR_SSL_CA` 弃用提示（测试标记为 DEPR），不影响测试结果。

## 目录结构

```text
.
├─ app/                     应用层（异常、响应、枚举、模型基类）
├─ bootstrap/               启动引导与调度注册
├─ config/                  配置（含 lsa.php）
├─ database/                根级迁移与种子
├─ docs/                    架构、数据库、API、任务书与交付文档
├─ modules/                 业务模块（见「模块划分」）
├─ public/                  入口与构建产物
├─ routes/
│  ├─ api_v1.php            产品 API 路由
│  └─ web.php
├─ tests/                   单元与功能测试
└─ web/                     后台前端（Vue 3 + Vite）
   └─ src/views/platform/   平台运营页面
```

## 文档

| 文档 | 说明 |
| --- | --- |
| [总体技术架构](docs/第一份：LSA%20总体技术架构%20V1.0.md) | 架构、技术选型与关键决策 |
| [数据库设计](docs/第二份：LSA_数据库设计_V1.1.md) | 表结构与字段说明 |
| [API 接口规范](docs/第三份：LSA_API接口规范_V1.1.md) | 接口、错误码、事件与签名 |
| [开发任务书](docs/第四份：LSA%20Cursor%20开发任务书%20V1.0.md) | 分阶段实施与验收标准 |
| [部署文档](docs/implementation/10-deployment.md) | 环境、安装、Nginx、常驻进程 |
| [产品接入说明](docs/implementation/10-product-onboarding.md) | 接入流程、签名、Webhook 联调 |
| [后台使用说明](docs/implementation/10-admin-guide.md) | 各菜单功能说明 |
| [API 交付说明](docs/implementation/10-api.md) | 接口清单与示例 |
| [测试报告](docs/implementation/10-test-report.md) | 测试分层与覆盖矩阵 |
| [安全审计](docs/implementation/10-security-audit.md) | 控制项、风险与建议 |
| [已知问题](docs/implementation/10-known-issues.md) | 限制与后续计划 |

## 部署

生产环境需要：

1. Nginx + PHP-FPM + MySQL 8 + Redis；
2. 常驻队列 Worker：`php artisan queue:work`；
3. 调度器：`php artisan schedule:run`（每分钟）或 `php artisan schedule:work`；
4. 后台前端构建：`cd web && yarn build`。

详细步骤见 [部署文档](docs/implementation/10-deployment.md)。

## 安全

- 产品 Secret 与 Webhook 密钥均加密存储，仅在签发/轮换时返回一次；
- API 使用 HMAC-SHA256 + 时间戳窗口 + Nonce 防重放；
- 后台敏感操作写入审计日志；
- 生产必须设置 `APP_DEBUG=false` 并显式配置支付密钥；
- 建议在网关层按 Key ID / IP 增加限流，并对 Webhook 目标地址做 SSRF 校验。

如发现安全问题，请勿公开提交 Issue，请通过仓库提供的联系方式私下反馈。

## 路线图

- [ ] 产品、租户、订阅、积分、订单等历史模块的后台 Vue 页面
- [ ] 产品 API 限流与配额
- [ ] Webhook SSRF 防护与端点健康检查
- [ ] Outbox 死信队列与告警
- [ ] OpenAPI / Swagger 自动生成
- [ ] 运营统计趋势图与数据导出
- [ ] 浏览器时区展示与国际化

## 贡献

欢迎 Issue 与 Pull Request：

1. Fork 仓库并创建特性分支；
2. 保持 `declare(strict_types=1);` 与 PSR-12；
3. 提交前执行：

```bash
./vendor/bin/pint
php artisan test
```

4. 在 PR 中说明变更内容、影响范围与验证方式。

## 开源协议与致谢

本项目基于 [Apache License 2.0](LICENSE.txt) 开源。

项目脚手架与后台基础能力来自 [CatchAdmin](https://github.com/JaguarJack/catch-admin)，感谢其作者与社区。使用或二次分发时请遵守上游项目的许可与署名要求。
