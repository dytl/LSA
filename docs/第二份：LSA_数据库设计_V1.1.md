# LSA 数据库设计 V1.1

-   文档版本：V1.1（根据 API 规范 V1.1 和四项最终决策修订）
-   日期：2026-11-23
-   状态：核心数据模型已按四项决策修订；正式迁移前仍需完成运营参数配置和技术评审
-   数据库：MySQL 8.0+
-   后端：Laravel + CatchAdmin
-   主键建议：ULID，`CHAR(26)`

## 1. 数据库设计前提

### 1.1 已确认的架构决策

1.  LSA 是所有产品唯一的商业化管理中心。
2.  所有产品独立代码库、独立部署、独立数据库。
3.  LSA 不直接访问产品业务数据库，双方通过标准 API 交互。
4.  AI 模型由产品自行调用，产品管理模型供应商、API
    Key、Prompt、模型选择和业务调用。
5.  产品向 LSA 上报真实用量，LSA
    统一维护模型成本价格和产品积分换算规则，并负责预扣、结算、释放和统计。
6. 套餐目录和模型成本/积分计价规则可统一维护，套餐订阅和权益按产品生效。
7. 每个 LSA 租户在每个产品下拥有独立钱包；V1 不支持跨产品积分共享、转移或合并。
8. 产品服务端通过 HMAC-SHA256 认证调用 LSA；用户登录仍由产品负责，LSA 通过服务端身份映射确定租户和用户。
9. 一次产品业务请求对应一个 reservation，可包含多条 usage_events，最终生成一条 settlement。
10. 实际消费超过原预扣时允许补充预扣，但必须校验可用余额、累计额度和补扣次数，不允许负余额。
11. 积分按充值、套餐发放、赠送、退款/冲正等来源建立批次；支持有效期，按 FEFO（最早到期优先）扣减。
12. 模型成本价与客户积分换算规则分离管理，结算必须保存价格版本、规则版本及计算快照。

### 1.2 积分账户关系

``` mermaid
flowchart TB
    C["LSA 统一套餐目录"]
    C --> A["驰策 AI 订阅"]
    C --> B["车牌识别订阅"]
    A --> W1["驰策 AI 独立钱包"]
    B --> W2["车牌识别独立钱包"]
    W1 -. "不可跨产品消费" .- W2
```

套餐定义可以共用；套餐订阅按产品独立；积分账户按租户和产品独立。

## 2. 数据库模块划分

| 业务域 | 表数量 | 主要职责 |
|---|---:|---|
| 身份与租户 | 5 | 用户、租户、成员、身份映射 |
| 产品管理 | 3 | 产品注册、接入凭证、产品配置 |
| 套餐与订阅 | 8 | 套餐、适用产品、价格、权益、订阅、积分发放规则 |
| 订单与支付 | 5 | 订单、明细、充值商品、支付和退款 |
| 积分账户 | 6 | 账户组、钱包、积分批次、分配、补扣、账本 |
| AI 计价 | 4 | 供应商、模型、模型成本价格、积分计价规则 |
| 用量与结算 | 5 | 预扣、用量事件、汇总结算、结算明细、Outbox |
| 平台运营 | 4 | Webhook、审计、系统配置等 |

> 以上按核心业务表归属统计，共 40 张核心表；完整清单见第 12 节。

## 3. ER 总体关系

```mermaid
erDiagram
    users ||--o{ tenant_members : joins
    tenants ||--o{ tenant_members : has
    products ||--o{ product_tenants : supports
    tenants ||--o{ product_tenants : maps
    products ||--o{ product_user_mappings : maps
    tenants ||--o{ product_user_mappings : scopes
    products ||--o{ product_credentials : has
    products ||--o{ plan_products : supports
    plans ||--o{ plan_products : offers
    plans ||--o{ plan_prices : priced
    plans ||--o{ plan_entitlements : grants
    entitlements ||--o{ plan_entitlements : defines
    plans ||--o{ plan_credit_grants : grants_credits
    tenants ||--o{ subscriptions : subscribes
    products ||--o{ subscriptions : scopes
    plans ||--o{ subscriptions : selects
    subscriptions ||--o{ subscription_entitlements : snapshots
    tenants ||--o{ orders : places
    orders ||--o{ order_items : contains
    products ||--o{ credit_packages : sells
    orders ||--o{ payment_transactions : paid_by
    orders ||--o{ refunds : refunded_by
    tenants ||--o{ wallets : owns
    products ||--o{ wallets : scopes
    wallets ||--o{ credit_lots : contains
    wallets ||--o{ credit_ledger_entries : records
    wallets ||--o{ credit_reservations : freezes
    credit_lots ||--o{ credit_reservation_allocations : allocated
    credit_reservations ||--o{ credit_reservation_allocations : reserves
    credit_reservations ||--o{ credit_reservation_topups : topped_up
    credit_reservations ||--o| settlements : settles
    settlements ||--o{ settlement_items : contains
    usage_events ||--o| settlement_items : priced_as
    ai_providers ||--o{ ai_models : provides
    ai_models ||--o{ model_pricing_versions : priced
    products ||--o{ credit_pricing_rules : configures
    ai_models ||--o{ credit_pricing_rules : references
    credit_reservations ||--o{ usage_events : collects
    products ||--o{ webhook_endpoints : registers
    webhook_endpoints ||--o{ webhook_deliveries : delivers
```

ER 图展示主要业务关系；外键是否全部物理化，应结合 Laravel migration 顺序和高并发账务表的写入策略评审。所有核心关系仍须在服务层进行租户与产品归属校验。

## 4. 身份与租户模块

### 4.1 `users` --- 统一用户

  字段            类型           说明
  --------------- -------------- --------------
  id              CHAR(26)       ULID 主键
  username        VARCHAR(100)   用户名
  email           VARCHAR(190)   邮箱
  phone           VARCHAR(32)    手机号
  password        VARCHAR(255)   密码哈希
  status          TINYINT        状态
  last_login_at   DATETIME       最近登录时间
  created_at      DATETIME       创建时间
  updated_at      DATETIME       更新时间
  deleted_at      DATETIME       软删除时间

索引与约束：PRIMARY
KEY(id)；UNIQUE(username)、UNIQUE(email)、UNIQUE(phone)。如字段允许
NULL，需明确空值语义、规范化和验证策略。

### 4.2 `tenants` --- LSA 商业化租户

  字段            类型           说明
  --------------- -------------- ----------
  id              CHAR(26)       主键
  tenant_code     VARCHAR(64)    租户编码
  tenant_name     VARCHAR(190)   企业名称
  tenant_type     VARCHAR(32)    企业类型
  contact_name    VARCHAR(100)   联系人
  contact_phone   VARCHAR(32)    联系电话
  status          TINYINT        租户状态
  created_at      DATETIME       创建时间
  updated_at      DATETIME       更新时间

约束：UNIQUE(tenant_code)。

此处 tenant 是 LSA 商业化租户，不等同于产品内部的门店、公司或组织架构。

### 4.3 `tenant_members` --- 租户成员

  字段         类型          说明
  ------------ ------------- --------------------
  id           CHAR(26)      主键
  tenant_id    CHAR(26)      LSA 租户
  user_id      CHAR(26)      LSA 用户
  role         VARCHAR(32)   owner/admin/member
  status       TINYINT       状态
  joined_at    DATETIME      加入时间
  created_at   DATETIME      创建时间

约束：UNIQUE(tenant_id, user_id)；INDEX(user_id, status)。

### 4.4 `product_tenants` --- 产品租户映射

  字段                   类型           说明
  ---------------------- -------------- -----------------
  id                     CHAR(26)       主键
  tenant_id              CHAR(26)       LSA 租户
  product_id             CHAR(26)       产品
  external_tenant_id     VARCHAR(100)   产品内部租户 ID
  external_tenant_code   VARCHAR(100)   产品租户编码
  status                 TINYINT        映射状态
  created_at             DATETIME       创建时间

约束：UNIQUE(tenant_id, product_id)；UNIQUE(product_id,
external_tenant_id)。

### 4.5 `product_user_mappings` --- 产品用户映射

  字段               类型           说明
  ------------------ -------------- -----------------
  id                 CHAR(26)       主键
  product_id         CHAR(26)       产品
  tenant_id          CHAR(26)       LSA 租户
  user_id            CHAR(26)       LSA 用户
  external_user_id   VARCHAR(100)   产品内部用户 ID
  status             TINYINT        状态
  created_at         DATETIME       创建时间

约束：UNIQUE(product_id, tenant_id, user_id)；UNIQUE(product_id, tenant_id, external_user_id)；INDEX(tenant_id, product_id)。外部用户 ID 的唯一范围必须包含 tenant_id，避免不同租户存在相同外部用户编号时发生冲突。

## 5. 产品管理模块

### 5.1 `products` --- 产品注册表

  字段           类型           说明
  -------------- -------------- ----------
  id             CHAR(26)       主键
  product_code   VARCHAR(64)    产品编码
  product_name   VARCHAR(190)   产品名称
  description    TEXT           产品描述
  base_url       VARCHAR(500)   产品地址
  status         TINYINT        状态
  config         JSON           产品配置
  created_at     DATETIME       创建时间
  updated_at     DATETIME       更新时间

约束：UNIQUE(product_code)；INDEX(status)。

产品编码示例：`chice_ai`、`daily_poster`、`plate_recognition`。

### 5.2 `product_credentials` --- 产品 HMAC 接入凭证

| 字段 | 类型 | 说明 |
|---|---|---|
| id | CHAR(26) | ULID 主键 |
| product_id | CHAR(26) | 所属产品 |
| key_id | VARCHAR(64) | 凭证公开标识 |
| secret_encrypted | TEXT | HMAC Secret 加密密文，使用 KMS/应用密钥加密 |
| secret_fingerprint | CHAR(64) | Secret 指纹，用于管理端识别，不可用于验签 |
| environment | VARCHAR(20) | test/live |
| scopes | JSON | 允许调用的接口权限范围 |
| status | VARCHAR(20) | ACTIVE/ROTATING/REVOKED/EXPIRED |
| valid_from | DATETIME | 生效时间 |
| expires_at | DATETIME | 过期时间，可空 |
| rotated_from_id | CHAR(26) | 轮换来源凭证，可空 |
| last_used_at | DATETIME | 最近使用时间 |
| created_at | DATETIME | 创建时间 |
| updated_at | DATETIME | 更新时间 |

约束：UNIQUE(key_id)；INDEX(product_id, environment, status)；INDEX(expires_at, status)。

**重要：** HMAC-SHA256 服务端需要使用原始共享密钥验证签名，因此不能只保存 `secret_hash`。LSA 必须保存受 KMS/应用密钥保护的 `secret_encrypted`，验签时在受控服务端解密使用；不得记录明文 Secret 或签名密钥。创建/轮换时仅向产品管理员展示一次。支持新旧凭证短期并行轮换，轮换完成后撤销旧凭证。时间戳、nonce/请求唯一标识、请求体摘要及签名校验由认证中间件执行；防重放记录建议使用 Redis TTL，不必为每个 nonce 建永久业务表。

### 5.3 `product_settings` --- 产品配置

  字段           类型           说明
  -------------- -------------- ----------
  id             CHAR(26)       主键
  product_id     CHAR(26)       产品
  config_key     VARCHAR(100)   配置名称
  config_value   JSON           配置内容
  is_encrypted   TINYINT        是否加密
  updated_at     DATETIME       更新时间

约束：UNIQUE(product_id, config_key)。

模型 API Key 由产品自身管理，不应放入 LSA 普通产品配置表。

## 6. 套餐与订阅模块

### 6.1 `plans` --- 套餐主表

  字段            类型           说明
  --------------- -------------- ---------------------
  id              CHAR(26)       主键
  plan_code       VARCHAR(64)    套餐编码
  plan_name       VARCHAR(100)   套餐名称
  description     TEXT           套餐介绍
  plan_type       VARCHAR(32)    套餐类型
  billing_cycle   VARCHAR(20)    month/year/lifetime
  status          TINYINT        状态
  sort_order      INT            排序
  created_at      DATETIME       创建时间
  updated_at      DATETIME       更新时间

约束：UNIQUE(plan_code)；INDEX(status, sort_order)。

### 6.2 `plan_products` --- 套餐适用产品

  字段         类型       说明
  ------------ ---------- ----------
  id           CHAR(26)   主键
  plan_id      CHAR(26)   套餐
  product_id   CHAR(26)   产品
  created_at   DATETIME   创建时间

约束：UNIQUE(plan_id, product_id)；INDEX(product_id, plan_id)。

### 6.3 `plan_prices` --- 套餐价格

  字段              类型          说明
  ----------------- ------------- --------------------
  id                CHAR(26)      主键
  plan_id           CHAR(26)      套餐
  price_code        VARCHAR(64)   价格编码
  billing_cycle     VARCHAR(20)   计费周期
  amount_minor      BIGINT        金额，最小货币单位
  currency          CHAR(3)       币种
  trial_days        INT           试用天数
  effective_from    DATETIME      生效时间
  effective_until   DATETIME      失效时间
  status            TINYINT       状态
  created_at        DATETIME      创建时间

约束：UNIQUE(price_code)；INDEX(plan_id, status)；INDEX(plan_id,
billing_cycle)。

价格变更应新增价格记录，订单和订阅保存历史价格快照，不覆盖已发生交易使用的价格。

### 6.4 `entitlements` --- 权益定义

  字段               类型           说明
  ------------------ -------------- -----------------------
  id                 CHAR(26)       主键
  entitlement_code   VARCHAR(100)   权益编码
  entitlement_name   VARCHAR(100)   权益名称
  entitlement_type   VARCHAR(20)    BOOLEAN/QUOTA/METERED
  unit               VARCHAR(32)    次、张、Token 等
  description        TEXT           说明
  status             TINYINT        状态
  created_at         DATETIME       创建时间

约束：UNIQUE(entitlement_code)。

### 6.5 `plan_entitlements` --- 套餐权益关联

  字段             类型          说明
  ---------------- ------------- -------------------------
  id               CHAR(26)      主键
  plan_id          CHAR(26)      套餐
  entitlement_id   CHAR(26)      权益定义
  limit_value      BIGINT        权益额度
  limit_mode       VARCHAR(20)   HARD/SOFT
  period           VARCHAR(20)   day/month/year/lifetime
  config           JSON          扩展规则
  created_at       DATETIME      创建时间

约束：UNIQUE(plan_id, entitlement_id)；INDEX(entitlement_id)。

### 6.6 `subscriptions` --- 产品订阅

  字段                   类型          说明
  ---------------------- ------------- --------------
  id                     CHAR(26)      主键
  subscription_no        VARCHAR(64)   订阅编号
  tenant_id              CHAR(26)      LSA 租户
  product_id             CHAR(26)      产品
  plan_id                CHAR(26)      套餐
  plan_price_id          CHAR(26)      套餐价格
  status                 VARCHAR(20)   订阅状态
  starts_at              DATETIME      开始时间
  current_period_start   DATETIME      当前周期开始
  current_period_end     DATETIME      当前周期结束
  trial_ends_at          DATETIME      试用结束
  canceled_at            DATETIME      取消时间
  auto_renew             TINYINT       是否自动续费
  plan_snapshot          JSON          套餐快照
  created_at             DATETIME      创建时间
  updated_at             DATETIME      更新时间

约束：UNIQUE(subscription_no)；INDEX(tenant_id, product_id,
status)；INDEX(product_id, status, current_period_end)。

V1
默认同一租户同一产品只有一个有效订阅。创建和变更时必须通过事务与锁控制并发，不能只依赖普通索引保证。

### 6.7 `subscription_entitlements` --- 订阅权益快照

  字段               类型           说明
  ------------------ -------------- --------------
  id                 CHAR(26)       主键
  subscription_id    CHAR(26)       订阅
  entitlement_id     CHAR(26)       权益定义
  entitlement_code   VARCHAR(100)   权益编码快照
  entitlement_type   VARCHAR(20)    权益类型
  limit_value        BIGINT         权益额度快照
  limit_mode         VARCHAR(20)    HARD/SOFT
  period             VARCHAR(20)    周期
  config_snapshot    JSON           规则快照
  created_at         DATETIME       创建时间

约束：UNIQUE(subscription_id,
entitlement_code)；INDEX(subscription_id)。

### 6.8 `plan_credit_grants` --- 套餐积分发放规则

| 字段 | 类型 | 说明 |
|---|---|---|
| id | CHAR(26) | 主键 |
| plan_id | CHAR(26) | 套餐 |
| product_id | CHAR(26) | 产品范围 |
| rule_code | VARCHAR(64) | 发放规则编码 |
| version | INT | 规则版本 |
| credits | BIGINT | 每次发放积分数量 |
| grant_timing | VARCHAR(20) | ON_SUBSCRIBE/RENEWAL/ONE_TIME |
| validity_days | INT | 有效天数；NULL 表示按规则长期有效 |
| grant_cycle | VARCHAR(20) | ONCE/MONTH/YEAR |
| effective_from | DATETIME | 生效时间 |
| effective_until | DATETIME | 结束时间 |
| status | TINYINT | 启用状态 |
| created_at | DATETIME | 创建时间 |

约束：UNIQUE(plan_id, product_id, rule_code, version)；INDEX(plan_id, product_id, status, effective_from)。同一订阅周期的实际发放以 `credit_lots.source_ref_type/source_ref_id/source_line_key` 做业务幂等，不因重复支付回调重复发放。套餐发放规则变更必须新增版本；发放时把规则版本及规则快照写入 `credit_lots.metadata`，不得追溯修改已发放批次。

## 7. 订单与支付模块

### 7.1 `orders` --- 订单主表

  字段                    类型           说明
  ----------------------- -------------- ----------------------------
  id                      CHAR(26)       主键
  order_no                VARCHAR(64)    订单编号
  tenant_id               CHAR(26)       租户
  product_id              CHAR(26)       产品
  order_type              VARCHAR(32)    NEW/RENEW/UPGRADE/RECHARGE
  total_amount_minor      BIGINT         订单总金额
  discount_amount_minor   BIGINT         优惠金额
  payable_amount_minor    BIGINT         应付金额
  currency                CHAR(3)        币种
  status                  VARCHAR(20)    订单状态
  idempotency_key         VARCHAR(100)   幂等键
  expires_at              DATETIME       支付截止
  paid_at                 DATETIME       支付时间
  created_at              DATETIME       创建时间
  updated_at              DATETIME       更新时间

约束：UNIQUE(order_no)；UNIQUE(tenant_id,
idempotency_key)；INDEX(tenant_id, status,
created_at)；INDEX(product_id, status)。

### 7.2 `order_items` --- 订单明细

  字段               类型           说明
  ------------------ -------------- ---------------
  id                 CHAR(26)       主键
  order_id           CHAR(26)       订单
  item_type          VARCHAR(32)    PLAN/CREDIT_PACKAGE
  item_id            CHAR(26)       套餐或商品 ID
  item_name          VARCHAR(190)   名称快照
  quantity           INT            数量
  unit_price_minor   BIGINT         单价
  amount_minor       BIGINT         金额
  snapshot           JSON           商品快照
  created_at         DATETIME       创建时间

约束：INDEX(order_id)。

### 7.3 `credit_packages` --- 充值积分商品

| 字段 | 类型 | 说明 |
|---|---|---|
| id | CHAR(26) | 主键 |
| product_id | CHAR(26) | 适用产品 |
| package_code | VARCHAR(64) | 商品编码 |
| package_name | VARCHAR(190) | 商品名称 |
| credits | BIGINT | 购买后发放积分 |
| price_minor | BIGINT | 售价，最小货币单位 |
| currency | CHAR(3) | 币种 |
| validity_days | INT | 有效天数；NULL 表示长期有效 |
| effective_from | DATETIME | 上架开始时间 |
| effective_until | DATETIME | 上架结束时间 |
| status | TINYINT | 状态 |
| created_at | DATETIME | 创建时间 |
| updated_at | DATETIME | 更新时间 |

约束：UNIQUE(product_id, package_code)；INDEX(product_id, status, effective_from)。订单明细 `item_type=CREDIT_PACKAGE`，`snapshot` 必须保存积分数量、有效期、商品价格和币种快照；商品后续改价不得影响已创建订单。

### 7.4 `payment_transactions` --- 支付交易

  字段                      类型           说明
  ------------------------- -------------- --------------
  id                        CHAR(26)       主键
  order_id                  CHAR(26)       订单
  payment_no                VARCHAR(64)    支付单号
  provider                  VARCHAR(32)    支付渠道
  provider_transaction_id   VARCHAR(128)   第三方交易号
  amount_minor              BIGINT         支付金额
  currency                  CHAR(3)        币种
  status                    VARCHAR(20)    支付状态
  paid_at                   DATETIME       支付时间
  callback_data             JSON           回调信息
  created_at                DATETIME       创建时间
  updated_at                DATETIME       更新时间

约束：UNIQUE(payment_no)；UNIQUE(provider,
provider_transaction_id)；INDEX(order_id,
status)。需明确第三方交易号未支付时的 NULL 处理。

### 7.5 `refunds` --- 退款记录

  字段                     类型           说明
  ------------------------ -------------- --------------
  id                       CHAR(26)       主键
  refund_no                VARCHAR(64)    退款编号
  order_id                 CHAR(26)       订单
  payment_transaction_id   CHAR(26)       原支付交易
  amount_minor             BIGINT         退款金额
  reason                   VARCHAR(255)   退款原因
  status                   VARCHAR(20)    退款状态
  provider_refund_id       VARCHAR(128)   第三方退款号
  refunded_at              DATETIME       退款时间
  created_at               DATETIME       创建时间

约束：UNIQUE(refund_no)；INDEX(order_id, status)。

支付退款和积分退款是两个独立业务动作，必须关联处理，不能假定支付退款自动等于积分退回。

## 8. 积分账户模块

### 8.1 `wallet_groups` --- 积分账户分组

用于预留未来共享账户能力，但 V1 只允许 PRODUCT 范围。

| 字段 | 类型 | 说明 |
|---|---|---|
| id | CHAR(26) | 主键 |
| tenant_id | CHAR(26) | LSA 租户 |
| group_code | VARCHAR(64) | 账户组编码 |
| scope_type | VARCHAR(20) | V1 固定 PRODUCT |
| scope_product_id | CHAR(26) | 产品范围，V1 必填 |
| status | TINYINT | 状态 |
| created_at | DATETIME | 创建时间 |

约束：UNIQUE(tenant_id, group_code)；UNIQUE(tenant_id, scope_type, scope_product_id)。V1 不创建 SHARED 账户组。

### 8.2 `wallets` --- 积分钱包

| 字段 | 类型 | 说明 |
|---|---|---|
| id | CHAR(26) | 主键 |
| wallet_group_id | CHAR(26) | 账户组 |
| tenant_id | CHAR(26) | LSA 租户 |
| product_id | CHAR(26) | 产品 |
| total_balance | BIGINT | 未消费积分总额，包含冻结部分 |
| frozen_balance | BIGINT | 当前冻结积分 |
| status | VARCHAR(20) | ACTIVE/FROZEN/CLOSED |
| version | BIGINT | 乐观锁版本 |
| created_at | DATETIME | 创建时间 |
| updated_at | DATETIME | 更新时间 |

约束：UNIQUE(wallet_group_id)；UNIQUE(tenant_id, product_id)；INDEX(product_id, status)。必须保证 `total_balance >= frozen_balance >= 0`。可用积分 = `total_balance - frozen_balance`。`total_balance` 应等于该钱包所有积分批次 `remaining_credits` 之和；`frozen_balance` 应等于所有批次 `frozen_credits` 之和。钱包是高频余额快照，积分批次和不可变流水是可追溯依据。

### 8.3 `credit_lots` --- 积分批次

充值、套餐发放、活动赠送、退款恢复和人工调整均形成独立积分批次。不可将不同来源、不同有效期的积分只合并成一个余额字段。

| 字段 | 类型 | 说明 |
|---|---|---|
| id | CHAR(26) | 主键 |
| lot_no | VARCHAR(64) | 批次编号 |
| wallet_id | CHAR(26) | 钱包 |
| tenant_id | CHAR(26) | 租户冗余校验字段 |
| product_id | CHAR(26) | 产品冗余校验字段 |
| source_type | VARCHAR(24) | RECHARGE/SUBSCRIPTION/GIFT/REFUND/ADJUSTMENT |
| source_ref_type | VARCHAR(40) | 来源业务类型，如 ORDER_ITEM/SUBSCRIPTION_CYCLE/GIFT_GRANT |
| source_ref_id | CHAR(26) | 来源业务 ID |
| source_line_key | VARCHAR(64) | 来源明细键，保证来源幂等 |
| granted_credits | BIGINT | 初始发放积分 |
| remaining_credits | BIGINT | 尚未消费积分，包含冻结部分 |
| frozen_credits | BIGINT | 当前冻结积分 |
| effective_at | DATETIME | 生效时间 |
| expires_at | DATETIME | 到期时间，NULL 表示不过期 |
| status | VARCHAR(20) | PENDING/ACTIVE/DEPLETED/EXPIRED/REVOKED |
| metadata | JSON | 商品、活动、退款等来源快照 |
| created_at | DATETIME | 创建时间 |
| updated_at | DATETIME | 更新时间 |

约束：UNIQUE(lot_no)；UNIQUE(wallet_id, source_type, source_ref_type, source_ref_id, source_line_key)；INDEX(wallet_id, status, expires_at, effective_at)；INDEX(tenant_id, product_id, created_at)。要求 `granted_credits >= remaining_credits >= frozen_credits >= 0`。批次可用积分 = `remaining_credits - frozen_credits`。发放、冻结、消费、释放、过期必须在事务中同步更新批次、钱包和账本。

有效期规则：只有 `effective_at <= 当前时间` 且 `expires_at IS NULL OR expires_at > 当前时间` 的批次可参与预扣。为避免预扣期间批次过期，预扣分配时不得选择 `expires_at <= reservation.expires_at` 的批次；若没有符合条件的批次，则不得冻结该批次。过期任务只过期未冻结余额；正常情况下不应存在跨过期时间的冻结分配。

### 8.4 `credit_reservation_allocations` --- 预扣批次分配

记录一个 reservation 从哪些积分批次冻结了多少积分。一个 reservation 可因初始预扣和多次补充预扣产生多条分配记录。

| 字段 | 类型 | 说明 |
|---|---|---|
| id | CHAR(26) | 主键 |
| reservation_id | CHAR(26) | 预扣记录 |
| wallet_id | CHAR(26) | 钱包 |
| credit_lot_id | CHAR(26) | 积分批次 |
| reserved_credits | BIGINT | 累计冻结数量 |
| consumed_credits | BIGINT | 最终消费数量 |
| released_credits | BIGINT | 已释放数量 |
| created_at | DATETIME | 创建时间 |
| updated_at | DATETIME | 更新时间 |

约束：UNIQUE(reservation_id, credit_lot_id)；INDEX(wallet_id, credit_lot_id)；INDEX(reservation_id)。要求 `reserved_credits = consumed_credits + released_credits` 在最终结算后成立；结算前 consumed/released 可为 0。补充预扣再次命中同一批次时累加 `reserved_credits`，但每次动作必须有独立 top-up 记录和账本流水。

### 8.5 `credit_ledger_entries` --- 积分不可变流水

| 字段 | 类型 | 说明 |
|---|---|---|
| id | CHAR(26) | 主键 |
| ledger_no | VARCHAR(64) | 流水编号 |
| wallet_id | CHAR(26) | 钱包 |
| credit_lot_id | CHAR(26) | 积分批次，可空（钱包级调整） |
| reservation_id | CHAR(26) | 预扣关联，可空 |
| reservation_allocation_id | CHAR(26) | 批次分配关联，可空 |
| tenant_id | CHAR(26) | 租户 |
| product_id | CHAR(26) | 产品 |
| entry_type | VARCHAR(32) | CREDIT_GRANT/RESERVE/TOPUP_RESERVE/CONSUME/RELEASE/EXPIRE/REFUND_CREDIT/REVERSAL/ADJUSTMENT |
| balance_delta | BIGINT | 钱包 total_balance 变化 |
| frozen_delta | BIGINT | 钱包 frozen_balance 变化 |
| balance_after | BIGINT | 变更后总余额 |
| frozen_after | BIGINT | 变更后冻结余额 |
| business_type | VARCHAR(40) | 来源业务类型 |
| business_id | CHAR(26) | 来源业务 ID |
| idempotency_key | VARCHAR(120) | 幂等键 |
| description | VARCHAR(255) | 说明 |
| metadata | JSON | 批次来源、计算和操作快照 |
| created_at | DATETIME | 发生时间 |

约束：UNIQUE(ledger_no)；UNIQUE(wallet_id, idempotency_key)；INDEX(wallet_id, created_at)；INDEX(credit_lot_id, created_at)；INDEX(tenant_id, product_id, created_at)；INDEX(business_type, business_id)。流水只追加，不允许 UPDATE/DELETE。

核心流水语义：

| 类型 | balance_delta | frozen_delta | 批次变化 |
|---|---:|---:|---|
| CREDIT_GRANT | +N | 0 | 新建批次 remaining +N |
| RESERVE | 0 | +N | 批次 frozen +N |
| TOPUP_RESERVE | 0 | +N | 批次 frozen +N |
| CONSUME | -N | -N | 批次 remaining -N、frozen -N |
| RELEASE | 0 | -N | 批次 frozen -N |
| EXPIRE | -N | 0 | 批次 remaining -N（仅未冻结部分） |
| REFUND_CREDIT | +N | 0 | 按退款规则新建恢复批次 |
| REVERSAL/ADJUSTMENT | 正负按业务 | 正负按业务 | 必须关联原业务并记录原因 |

消费时钱包余额减少；释放时只减少冻结额；过期时减少总余额。退款恢复原则上创建新批次并关联原批次/订单，不回写已消费批次的历史数值。

### 8.6 `credit_reservation_topups` --- 补充预扣申请记录

| 字段 | 类型 | 说明 |
|---|---|---|
| id | CHAR(26) | 主键 |
| reservation_id | CHAR(26) | 原 reservation |
| wallet_id | CHAR(26) | 钱包 |
| topup_no | VARCHAR(64) | 补扣编号 |
| idempotency_key | VARCHAR(120) | 本次补扣幂等键 |
| requested_credits | BIGINT | 请求补扣数量 |
| granted_credits | BIGINT | 实际冻结数量，成功时等于请求量 |
| status | VARCHAR(24) | SUCCEEDED/INSUFFICIENT/REJECTED/LIMIT_EXCEEDED |
| attempt_no | INT | 本 reservation 补扣尝试序号 |
| rejection_code | VARCHAR(64) | 失败原因码 |
| created_at | DATETIME | 创建时间 |
| completed_at | DATETIME | 完成时间 |

约束：UNIQUE(topup_no)；UNIQUE(reservation_id, idempotency_key)；UNIQUE(reservation_id, attempt_no)；INDEX(wallet_id, status, created_at)。失败尝试也必须留痕，但不得部分冻结；成功后在同一事务内写入批次分配、钱包余额、账本流水和 reservation 累计冻结额度。补扣次数和累计上限由 LSA 管理端配置，不写死为代码常量。

## 9. AI 模型与积分计价模块

### 9.1 `ai_providers` --- AI 服务供应商

  字段            类型           说明
  --------------- -------------- ------------
  id              CHAR(26)       主键
  provider_code   VARCHAR(64)    供应商编码
  provider_name   VARCHAR(100)   供应商名称
  status          TINYINT        状态
  config          JSON           公共信息
  created_at      DATETIME       创建时间

约束：UNIQUE(provider_code)。

### 9.2 `ai_models` --- AI 模型目录

  字段           类型           说明
  -------------- -------------- -------------------------
  id             CHAR(26)       主键
  provider_id    CHAR(26)       供应商
  model_code     VARCHAR(100)   模型编码
  model_name     VARCHAR(190)   模型名称
  model_type     VARCHAR(32)    TEXT/IMAGE/VIDEO/AUDIO
  billing_unit   VARCHAR(32)    TOKEN/IMAGE/SECOND/CALL
  status         TINYINT        状态
  metadata       JSON           模型信息
  created_at     DATETIME       创建时间

约束：UNIQUE(provider_id, model_code)；INDEX(model_type, status)。

### 9.3 `model_pricing_versions` --- 模型成本价格版本

  字段                       类型             说明
  -------------------------- ---------------- -----------------------
  id                         CHAR(26)         主键
  model_id                   CHAR(26)         模型
  version                    INT              价格版本
  currency                   CHAR(3)          币种
  input_price_per_million    DECIMAL(20,10)   每百万输入 Token 单价
  output_price_per_million   DECIMAL(20,10)   每百万输出 Token 单价
  image_price                DECIMAL(20,10)   图片单价
  video_price_per_second     DECIMAL(20,10)   视频每秒单价
  fixed_call_price           DECIMAL(20,10)   单次调用价格
  effective_from             DATETIME         生效时间
  effective_until            DATETIME         结束时间
  status                     TINYINT          状态
  created_at                 DATETIME         创建时间

约束：UNIQUE(model_id, version)；INDEX(model_id, status,
effective_from)。

实际使用时应按模型计费类型选择适用价格字段。模型成本计算结果需采用精确小数或统一最小货币单位整数，不能使用浮点数。

### 9.4 `credit_pricing_rules` --- 产品积分换算规则

  字段                 类型           说明
  -------------------- -------------- ------------------------------
  id                   CHAR(26)       主键
  product_id           CHAR(26)       产品
  feature_code         VARCHAR(100)   功能编码
  model_id             CHAR(26)       模型
  rule_code            VARCHAR(64)    规则编码
  version              INT            规则版本
  billing_mode         VARCHAR(32)    TOKEN/IMAGE/VIDEO/CALL/FIXED
  input_credit_rate    BIGINT         每百万输入 Token 积分
  output_credit_rate   BIGINT         每百万输出 Token 积分
  image_credit_rate    BIGINT         每张图片积分
  video_credit_rate    BIGINT         每秒视频积分
  fixed_credits        BIGINT         固定积分
  minimum_credits      BIGINT         最低积分
  rounding_mode        VARCHAR(20)    舍入规则
  effective_from       DATETIME       生效时间
  effective_until      DATETIME       结束时间
  status               TINYINT        状态
  created_at           DATETIME       创建时间

约束：UNIQUE(product_id, rule_code, version)；INDEX(product_id,
feature_code, model_id, status)。

模型成本价格与客户积分售价分开保存。同样模型用量在不同产品中可以采用不同积分规则。规则变更必须新增版本，结算保存规则版本和快照。

## 10. 用量与结算模块

### 10.1 `credit_reservations` --- 一次业务请求的积分预扣

一个 reservation 对应产品侧一次完整业务请求，而不是一次模型 HTTP 调用。

| 字段 | 类型 | 说明 |
|---|---|---|
| id | CHAR(26) | 主键 |
| reservation_no | VARCHAR(64) | 预扣编号 |
| request_id | VARCHAR(100) | 产品业务请求唯一 ID |
| tenant_id | CHAR(26) | LSA 租户 |
| product_id | CHAR(26) | 产品 |
| user_id | CHAR(26) | LSA 用户，可空 |
| wallet_id | CHAR(26) | 钱包 |
| feature_code | VARCHAR(100) | 产品功能编码 |
| estimated_credits | BIGINT | 初始预估积分 |
| initial_reserved_credits | BIGINT | 首次冻结积分 |
| topup_total_credits | BIGINT | 累计成功补充冻结积分 |
| reserved_credits | BIGINT | 累计冻结额度，初始 + 补扣 |
| status | VARCHAR(24) | RESERVED/AWAITING_TOPUP/SETTLED/RELEASED/EXPIRED/REVIEW_REQUIRED |
| idempotency_key | VARCHAR(120) | 预扣请求幂等键 |
| request_snapshot | JSON | 预扣参数、业务上下文摘要 |
| expires_at | DATETIME | 预扣有效期 |
| settled_at | DATETIME | 结算时间 |
| released_at | DATETIME | 完全释放时间 |
| created_at | DATETIME | 创建时间 |
| updated_at | DATETIME | 更新时间 |

约束：UNIQUE(reservation_no)；UNIQUE(product_id, tenant_id, request_id)；UNIQUE(product_id, tenant_id, idempotency_key)；INDEX(wallet_id, status, expires_at)；INDEX(tenant_id, product_id, created_at)。`reserved_credits` 表示该 reservation 生命周期内成功冻结的累计总额；结算前该额度仍应全部处于冻结状态，结算时按实际消费扣除并释放差额。

状态规则：RESERVED 可上报用量并提交结算；实际积分超过冻结额度时进入 AWAITING_TOPUP；补扣成功后恢复 RESERVED 或继续等待结算；结算后 SETTLED；主动释放 RELEASED；超时需先核查产品请求状态再 EXPIRED 或 REVIEW_REQUIRED。不得仅因 TTL 到期就不核查地释放可能已发生模型调用的冻结积分。

### 10.2 `usage_events` --- 单次模型/资源用量事件

一个 reservation 可以包含多条 usage_events，每条代表一次实际模型调用或一个可计量资源事件。

| 字段 | 类型 | 说明 |
|---|---|---|
| id | CHAR(26) | 主键 |
| event_no | VARCHAR(64) | LSA 用量事件编号 |
| external_event_id | VARCHAR(120) | 产品侧事件唯一 ID |
| reservation_id | CHAR(26) | 所属预扣 |
| event_seq | INT | reservation 内事件序号 |
| tenant_id | CHAR(26) | 租户 |
| product_id | CHAR(26) | 产品 |
| user_id | CHAR(26) | 用户，可空 |
| feature_code | VARCHAR(100) | 功能编码 |
| provider_code_snapshot | VARCHAR(64) | 供应商编码快照 |
| model_id | CHAR(26) | LSA 模型目录 ID，可空 |
| model_code_snapshot | VARCHAR(100) | 模型编码快照 |
| billing_unit | VARCHAR(32) | TOKEN/IMAGE/SECOND/CALL/FIXED |
| input_tokens | BIGINT | 输入 Token |
| output_tokens | BIGINT | 输出 Token |
| image_count | BIGINT | 图片数量 |
| video_seconds | DECIMAL(16,4) | 视频秒数 |
| audio_seconds | DECIMAL(16,4) | 音频秒数 |
| call_count | BIGINT | 调用次数 |
| usage_status | VARCHAR(20) | SUCCESS/FAILED/PARTIAL/UNKNOWN |
| billable | TINYINT | 是否按规则计费，由 LSA 校验/判定 |
| raw_usage | JSON | 原始用量和供应商响应摘要 |
| payload_hash | CHAR(64) | 规范化上报内容摘要 |
| occurred_at | DATETIME | 产品侧实际发生时间 |
| reported_at | DATETIME | LSA 接收时间 |
| status | VARCHAR(20) | RECEIVED/VALIDATED/SETTLED/REJECTED |
| created_at | DATETIME | 创建时间 |

约束：UNIQUE(event_no)；UNIQUE(reservation_id, event_seq)；UNIQUE(product_id, tenant_id, external_event_id)；INDEX(tenant_id, product_id, occurred_at)；INDEX(model_id, occurred_at)；INDEX(reservation_id, status)。事件上报必须幂等。一个 event 一旦进入已结算状态不可修改/删除；迟到或纠错通过新事件/冲正流程处理。失败调用是否计费必须由明确的业务和供应商成本规则判定，不得简单把所有 FAILED 事件视为零成本。

### 10.3 `settlements` --- reservation 汇总结算主表

V1 明确一个 reservation 对应一条最终 settlement；不再使用单个 `usage_event_id` 或单个 `pricing_rule_id` 作为结算主表的必填字段。

| 字段 | 类型 | 说明 |
|---|---|---|
| id | CHAR(26) | 主键 |
| settlement_no | VARCHAR(64) | 结算编号 |
| reservation_id | CHAR(26) | 唯一预扣主体 |
| wallet_id | CHAR(26) | 钱包 |
| tenant_id | CHAR(26) | 租户 |
| product_id | CHAR(26) | 产品 |
| usage_event_count | INT | 纳入结算的用量事件数量 |
| total_reserved_credits | BIGINT | 初始冻结 + 成功补扣累计额度 |
| actual_credits | BIGINT | 最终实际扣除积分 |
| released_credits | BIGINT | 最终释放积分 |
| model_cost_amount | DECIMAL(20,10) | 模型成本汇总 |
| currency | CHAR(3) | 成本币种 |
| calculation_snapshot | JSON | 全量用量、计价版本和计算过程摘要 |
| status | VARCHAR(20) | SETTLED/REVERSED/PARTIALLY_REVERSED |
| idempotency_key | VARCHAR(120) | 结算幂等键，通常由 reservation 确定 |
| settled_at | DATETIME | 结算时间 |
| created_at | DATETIME | 创建时间 |

约束：UNIQUE(settlement_no)；UNIQUE(reservation_id)；UNIQUE(idempotency_key)；INDEX(wallet_id, settled_at)；INDEX(tenant_id, product_id, settled_at)。结算快照必须记录本次使用的模型成本价格版本、产品积分规则版本、每条 usage_event 的数量、成本和积分计算结果。

结算守恒：`total_reserved_credits = actual_credits + released_credits`。settlement 成功、钱包余额/冻结额变更、批次扣减/释放、allocation 更新、ledger 写入、usage_events 标记 SETTLED 必须在同一数据库事务中完成。

### 10.4 `settlement_items` --- 结算明细

每条明细对应一条 usage_event，保留多模型、多价格版本的计价结果，避免主表只能保存一个模型或一个规则版本。

| 字段 | 类型 | 说明 |
|---|---|---|
| id | CHAR(26) | 主键 |
| settlement_id | CHAR(26) | 汇总结算 |
| usage_event_id | CHAR(26) | 用量事件 |
| model_id | CHAR(26) | 模型，可空 |
| model_pricing_version_id | CHAR(26) | 模型成本价格版本，可空 |
| credit_pricing_rule_id | CHAR(26) | 产品积分规则版本记录 |
| pricing_rule_version | INT | 积分规则版本号 |
| input_tokens | BIGINT | 计价输入 Token 快照 |
| output_tokens | BIGINT | 计价输出 Token 快照 |
| image_count | BIGINT | 计价图片数快照 |
| video_seconds | DECIMAL(16,4) | 计价视频秒数快照 |
| call_count | BIGINT | 计价调用次数快照 |
| model_cost_amount | DECIMAL(20,10) | 本条模型成本 |
| credit_amount | BIGINT | 本条计费积分 |
| currency | CHAR(3) | 成本币种 |
| calculation_snapshot | JSON | 单条明细计价快照 |
| created_at | DATETIME | 创建时间 |

约束：UNIQUE(settlement_id, usage_event_id)；INDEX(usage_event_id)；INDEX(model_id, created_at)。一条 usage_event 在同一 settlement 中最多出现一次。

### 10.5 `outbox_events` --- 可靠消息事件

| 字段 | 类型 | 说明 |
|---|---|---|
| id | CHAR(26) | 主键 |
| event_type | VARCHAR(100) | 事件类型 |
| aggregate_type | VARCHAR(64) | 聚合类型 |
| aggregate_id | CHAR(26) | 聚合 ID |
| payload | JSON | 消息内容 |
| status | VARCHAR(20) | PENDING/SENT/FAILED |
| retry_count | INT | 重试次数 |
| next_retry_at | DATETIME | 下次重试时间 |
| published_at | DATETIME | 发送时间 |
| created_at | DATETIME | 创建时间 |

索引：INDEX(status, next_retry_at)；INDEX(aggregate_type, aggregate_id)。Outbox 必须与产生事件的业务数据在同一数据库事务中写入。

## 11. 平台运营模块

### 11.1 `webhook_endpoints` --- 产品回调配置

  字段                       类型           说明
  -------------------------- -------------- --------------
  id                         CHAR(26)       主键
  product_id                 CHAR(26)       产品
  endpoint_url               VARCHAR(500)   回调地址
  signing_secret_encrypted   TEXT           加密签名密钥
  event_types                JSON           订阅事件类型
  status                     TINYINT        状态
  created_at                 DATETIME       创建时间

索引：INDEX(product_id, status)。

### 11.2 `webhook_deliveries` --- 回调发送记录

  字段            类型          说明
  --------------- ------------- -------------
  id              CHAR(26)      主键
  endpoint_id     CHAR(26)      回调配置
  event_id        CHAR(26)      Outbox 事件
  delivery_no     VARCHAR(64)   发送编号
  payload         JSON          回调内容
  response_code   INT           HTTP 状态码
  response_body   TEXT          响应摘要
  status          VARCHAR(20)   发送状态
  retry_count     INT           重试次数
  next_retry_at   DATETIME      下次重试
  delivered_at    DATETIME      成功时间
  created_at      DATETIME      创建时间

约束：UNIQUE(endpoint_id, event_id)；UNIQUE(delivery_no)；INDEX(status,
next_retry_at)。

### 11.3 `audit_logs` --- 操作审计日志

  字段            类型           说明
  --------------- -------------- --------------
  id              CHAR(26)       主键
  actor_type      VARCHAR(32)    操作主体类型
  actor_id        VARCHAR(64)    操作主体 ID
  tenant_id       CHAR(26)       租户
  product_id      CHAR(26)       产品
  action          VARCHAR(100)   操作名称
  resource_type   VARCHAR(64)    资源类型
  resource_id     VARCHAR(64)    资源 ID
  ip_address      VARCHAR(45)    IP 地址
  user_agent      VARCHAR(500)   客户端信息
  changes         JSON           变更内容
  created_at      DATETIME       时间

索引：INDEX(tenant_id, created_at)；INDEX(actor_type, actor_id,
created_at)；INDEX(resource_type, resource_id)。

### 11.4 `system_configs` --- 平台系统配置

  字段           类型           说明
  -------------- -------------- ----------
  id             CHAR(26)       主键
  config_group   VARCHAR(64)    配置分组
  config_key     VARCHAR(100)   配置键
  config_value   JSON           配置值
  is_encrypted   TINYINT        是否加密
  description    VARCHAR(255)   配置说明
  updated_at     DATETIME       更新时间

约束：UNIQUE(config_group, config_key)。

## 12. 核心表清单

V1.1 共 **40 张核心表**。本次新增积分批次、批次分配、补充预扣申请、结算明细、套餐积分发放规则和充值积分商品等结构；表数量按下表统计。

| 序号 | 表名 | 业务域 |
|---:|---|---|
| 1 | users | 身份 |
| 2 | tenants | 租户 |
| 3 | tenant_members | 租户 |
| 4 | product_tenants | 身份映射 |
| 5 | product_user_mappings | 身份映射 |
| 6 | products | 产品 |
| 7 | product_credentials | 产品认证 |
| 8 | product_settings | 产品 |
| 9 | plans | 套餐 |
| 10 | plan_products | 套餐 |
| 11 | plan_prices | 套餐 |
| 12 | entitlements | 权益 |
| 13 | plan_entitlements | 权益 |
| 14 | subscriptions | 订阅 |
| 15 | subscription_entitlements | 权益快照 |
| 16 | plan_credit_grants | 套餐积分发放 |
| 17 | orders | 订单 |
| 18 | order_items | 订单 |
| 19 | credit_packages | 充值商品 |
| 20 | payment_transactions | 支付 |
| 21 | refunds | 退款 |
| 22 | wallet_groups | 积分账户 |
| 23 | wallets | 积分账户 |
| 24 | credit_lots | 积分批次 |
| 25 | credit_reservation_allocations | 预扣批次分配 |
| 26 | credit_reservation_topups | 补充预扣 |
| 27 | credit_ledger_entries | 积分账本 |
| 28 | ai_providers | AI 模型 |
| 29 | ai_models | AI 模型 |
| 30 | model_pricing_versions | 模型成本计价 |
| 31 | credit_pricing_rules | 产品积分计价 |
| 32 | credit_reservations | 积分预扣 |
| 33 | usage_events | 用量事件 |
| 34 | settlements | 汇总结算 |
| 35 | settlement_items | 结算明细 |
| 36 | outbox_events | 消息 |
| 37 | webhook_endpoints | 回调 |
| 38 | webhook_deliveries | 回调 |
| 39 | audit_logs | 审计 |
| 40 | system_configs | 系统配置 |

## 13. 数据库通用规范

### 13.1 主键与关联

- 核心业务主键统一 ULID，建议 `CHAR(26)`；编号字段仅用于展示，不作为跨表主键。
- 产品外部用户 ID、租户 ID 按字符串保存，不要求各产品统一主键。
- 关键关联建立外键；历史流水、支付、结算和批次来源使用 RESTRICT，不允许级联删除。
- 冗余保存的 `tenant_id`、`product_id` 必须与 wallet/reservation 归属一致，并在服务层或数据库约束/事务内校验。

### 13.2 租户与产品隔离

- 租户级业务表包含 `tenant_id`；产品级业务表包含 `product_id`。
- 钱包唯一范围为 `(tenant_id, product_id)`。所有积分查询、预扣、补扣、结算、退款必须同时校验产品和租户归属。
- 产品凭证确定 `product_id`，不得信任客户端传入的产品 ID；租户和用户必须通过已认证的身份映射解析。
- V1 禁止跨产品钱包扣款、积分转移和共享余额。

### 13.3 积分余额、批次与 FEFO

- 钱包 `total_balance` = 所有批次 `remaining_credits` 之和；钱包 `frozen_balance` = 所有批次 `frozen_credits` 之和。
- 可用余额 = `total_balance - frozen_balance`；批次可用余额 = `remaining_credits - frozen_credits`。
- 预扣按 FEFO：优先选择最早到期的有效批次；不过期批次排在有到期时间批次之后；到期时间相同按 `effective_at`、创建时间和批次 ID 稳定排序。
- 仅冻结在 reservation 预计过期时间之后仍有效的批次，避免冻结额度在 reservation 存续期间先行过期。
- 批次过期只处理未冻结余额；冻结中的积分不得由过期任务直接扣除。过期、发放、冻结、消费、释放均写不可变账本。

### 13.4 预扣和补充预扣并发安全

- 钱包、积分批次按固定顺序加锁（先 wallet，再按 FEFO 顺序锁 lot），避免并发超扣和死锁。
- 初始预扣和补充预扣均在事务中完成：锁钱包/批次 → 检查可用余额及运营限额 → 更新 lot → 更新 wallet → 写 allocation → 写 ledger → 更新 reservation/topup。
- 补充预扣必须全额成功或全额失败，不允许部分冻结；失败尝试记录在 `credit_reservation_topups`，但不得产生余额和批次变化。
- 通过 reservation 级锁保证同一 reservation 的补扣、结算、释放互斥；通过钱包行锁保证不同 reservation 并发时余额不为负。
- 单次补扣上限、累计冻结上限、补扣次数上限均由管理端配置并保留配置版本/审计记录，不在代码中硬编码。

### 13.5 统一结算与账务守恒

- 一个 reservation 最多一条最终 settlement；`settlements.reservation_id` 必须唯一。
- 一个 reservation 可以有多条 usage_events；每条事件最多归属一个 settlement_item。
- 结算前校验所有纳入本次结算的事件、计价版本、事件幂等和实际积分；若实际积分高于冻结额度，返回差额并进入 AWAITING_TOPUP，不得直接扣未冻结余额。
- 结算事务同时完成 settlement、settlement_items、lot 消费/释放、allocation、wallet、ledger 和 usage_event 状态变更。
- 守恒公式：`total_reserved_credits = actual_credits + released_credits`；各 allocation 也必须满足 `reserved_credits = consumed_credits + released_credits`。
- 结算后用量事件锁定。纠错只能通过新调整/冲正业务完成，不得改写历史结算快照。

### 13.6 积分账本不可变

禁止 UPDATE/DELETE 历史 `credit_ledger_entries`。余额是当前快照，批次是来源与有效期载体，账本是审计依据。三者必须在同一事务中更新。人工调整必须记录操作人、原因、审批/工单引用和前后余额。

### 13.7 幂等要求

| 操作 | 幂等依据 |
|---|---|
| 创建订单 | tenant_id + idempotency_key |
| 支付回调 | provider + provider_transaction_id + 回调事件标识 |
| 充值发放积分 | credit_lot 来源业务唯一键 |
| 套餐周期发放积分 | subscription_id + 周期标识 + grant rule |
| 赠送积分 | grant/活动业务 ID + line key |
| 初始积分预扣 | product_id + tenant_id + request_id |
| 补充预扣 | reservation_id + idempotency_key |
| 用量上报 | product_id + tenant_id + external_event_id（并校验 payload_hash） |
| 最终结算 | reservation_id |
| 释放预扣 | reservation_id + release idempotency key |
| 退款 | refund_no + 原支付交易 |
| Webhook 投递 | endpoint_id + event_id |

同一幂等键但请求内容摘要不同，应返回冲突错误，不得将其视为原请求成功。

### 13.8 数据精度

| 数据 | 存储类型 |
|---|---|
| 积分余额与变动 | BIGINT |
| Token/图片/调用数量 | BIGINT |
| 视频/音频秒数 | DECIMAL(16,4) |
| 人民币及其他法币金额 | BIGINT，最小货币单位 |
| 模型成本价格 | DECIMAL(20,10) 或更高精度 DECIMAL |
| 成本计算结果 | DECIMAL 或统一最小货币单位整数 |

禁止使用 FLOAT/DOUBLE 进行金额、成本和积分计算。舍入模式应在积分计价规则中显式配置。

### 13.9 时间、状态与审计

- 数据库时间统一存 UTC；API 输入输出使用 ISO 8601，产品展示按租户时区转换。
- 有效期采用左闭右开语义：`effective_at <= now < expires_at`。
- 状态变更必须通过领域服务和事务完成，禁止在后台直接改表绕过账本。
- 认证密钥、Webhook Secret 使用加密存储；普通日志不得记录密钥、完整签名或敏感支付数据。
- 关键运营参数变更记录审计日志，包括预扣上限、补扣次数、批次有效期策略和积分计价规则。

### 13.10 索引与数据保留

- 流水、用量、审计和 webhook 大表按租户、产品、时间组合索引。
- 所有幂等唯一索引必须与 API 规范保持一致。
- 高频查询先依据真实 SQL 和 EXPLAIN 调整索引，不盲目堆叠索引。
- V1 不立即分库分表；未来按用量、流水增长情况评估归档和按时间分区。

## 14. V1.1 已落实的决策与待配置事项

### 14.1 四项正式决策

| 决策 | 最终规则 | 数据库落实 |
|---|---|---|
| 产品认证 | HMAC-SHA256 为 V1 唯一产品服务端认证方式 | `product_credentials` 保存加密 Secret、key_id、scope、轮换和状态字段 |
| 预扣超额 | 允许补充预扣，余额不足不允许负余额 | `credit_reservation_topups`、批次分配、reservation 状态和事务规则 |
| 结算粒度 | 一个 reservation 汇总多次模型调用，统一结算 | `settlements` 唯一 reservation；`settlement_items` 对应多条 usage_events |
| 积分包 | 支持充值、套餐发放、赠送及有效期 | `credit_packages`、`plan_credit_grants`、`credit_lots` 和 FEFO |

### 14.2 开发前仍需配置的运营参数（不是架构待决策）

1. 各产品/功能的默认预扣估算策略。
2. 单次预扣上限、reservation 累计冻结上限、补扣次数上限。
3. reservation 默认有效期、超时核查时间和异常人工处理 SLA。
4. 充值积分、套餐积分、赠送积分的默认有效期及退款政策。
5. 失败/超时/未知状态模型调用的计费判定规则。
6. 各模型成本价格、积分换算率、舍入方式和价格版本生效时间。
7. 支付渠道、支付回调验签及退款渠道的具体实现。
8. 套餐续费周期、积分发放时点、取消订阅后剩余积分处理规则。

这些参数应通过后台配置、版本快照和审计日志管理，不应将示例数值写死在代码中。

## 15. 数据库设计结论

LSA V1.1 采用 Laravel + CatchAdmin、MySQL 8.0+ 的模块化单体数据库设计。产品保持独立代码库、独立部署和独立数据库；LSA 不直接访问产品业务库，通过标准 API 统一管理身份映射、套餐订阅、权益、订单支付、积分账户、模型计价、用量和结算。

积分体系采用“租户 + 产品”独立钱包，钱包余额由积分批次汇总；积分来源和有效期通过 `credit_lots` 管理，按 FEFO 分配冻结。一个业务请求创建一个 reservation，可包含多条 usage_events；超额时通过补充预扣记录追加冻结；最终由一条 settlement 汇总，并通过 settlement_items 保存每次模型调用的计价结果。

账务采用钱包快照 + 积分批次 + 不可变流水三层结构。发放、预扣、补扣、消费、释放、过期、退款和冲正必须事务化并具备幂等约束。所有结算保存模型成本价格版本、积分规则版本和计算快照。

本文档是 V1.1 数据库逻辑设计基线，不等同于可直接执行的 Laravel migration。正式开发前仍需将字段类型、外键、索引、MySQL CHECK 约束、状态枚举和并发锁顺序转成迁移脚本及自动化测试。第四份 Cursor 开发任务书应以本版数据库设计和《LSA API 接口规范 V1.1》为依据。
