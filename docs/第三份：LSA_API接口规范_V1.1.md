# LSA API 接口规范 V1.1

-   文档版本：V1.1（四项核心决策已确认）
-   日期：2026-11-23
-   对应文档：LSA 总体技术架构 V1.0、LSA 数据库设计 V1.0
-   后端建议：Laravel + CatchAdmin
-   API 风格：RESTful JSON API
-   当前状态：四项核心决策已冻结；接口字段与业务流程作为 V1 开发基线，仍有少量运营参数待配置确认

------------------------------------------------------------------------

## 1. 设计目标与基本原则

LSA
是所有接入产品统一的商业化管理中心。产品独立部署、独立数据库，通过服务端
API 与 LSA 交互。

### 1.1 已确认的架构约束

1.  LSA
    统一管理商业化用户、租户、产品、套餐、订阅、权益、订单、支付、积分账户、账本、用量和结算。
2.  每个产品独立代码库、独立部署、独立数据库；LSA
    不直接访问产品业务数据库。
3.  产品自行调用 AI 模型，并自行管理模型供应商、API
    Key、Prompt、模型选择及调用参数。
4.  产品上报真实用量；LSA
    根据自身维护的模型成本价格和积分换算规则计算最终积分。
5.  套餐目录和积分计价规则前期共用。
6.  积分账户按"LSA 租户 + 产品"隔离，不允许跨产品直接消费。
7.  V1 不建设 AI Gateway。
8.  所有关键写操作必须支持幂等；积分账户、账本和结算必须事务化。
9.  V1 产品服务端唯一认证方案为 HMAC-SHA256，不同时开放 API Key-only 或 Bearer-only 产品认证。
10. 实际用量超过预扣时允许补充预扣；补充预扣必须检查可用余额、受额度限制，不允许负余额。
11. 一个业务请求对应一个 reservation；该 reservation 可包含多条 usage events，最终统一结算一次。
12. V1 支持充值积分、套餐发放积分、运营赠送积分及积分有效期；按积分批次管理，钱包仍按租户 + 产品隔离。

### 1.2 API 设计原则

-   所有产品 API 均由产品服务端调用，不允许浏览器直接持有产品 Secret。
-   所有接口使用 HTTPS。
-   请求必须能识别调用产品、商业化租户和业务请求。
-   客户端传入的 `tenant_id`、`user_id` 不能单独作为授权依据。
-   所有资源查询必须校验产品归属和租户归属。
-   金额使用整数最小货币单位；积分和 Token
    使用整数；视频秒数使用十进制字符串。
-   所有时间使用 ISO 8601 / RFC 3339
    格式，统一带时区；数据库内部建议统一 UTC。
-   API 采用 `/api/v1` 版本前缀。
-   对外响应结构保持统一，业务状态与 HTTP 状态码分开表达。
-   不向产品暴露模型供应商 Secret、其他产品数据或 LSA 内部管理信息。

------------------------------------------------------------------------

## 2. 接入角色与权限边界

### 2.1 调用角色

  -------------------------------------------------------------------------------------------------
  角色                    说明                       典型操作
  ----------------------- -------------------------- ----------------------------------------------
  产品服务端              通过产品凭证调用 LSA       租户映射、订阅查询、积分预扣、用量上报

  LSA 平台管理员          通过管理后台操作           产品管理、套餐管理、计价规则、订单和账务管理

  租户管理员              通过产品或 LSA             查看订阅、余额、订单等
                          授权界面操作               

  Webhook 接收端          产品提供的服务端回调地址   接收订阅、支付、积分结算等事件
  -------------------------------------------------------------------------------------------------

V1
的产品服务凭证不等同于终端用户登录凭证。产品服务端身份用于证明"哪个产品在调用"，用户身份用于记录"哪个用户触发业务"，二者必须分开。

### 2.2 产品服务端可调用范围

产品凭证只能访问已授权产品范围内的资源。产品不能通过修改请求中的
`product_id` 访问其他产品的数据。

建议按凭证配置权限范围：

-   `tenant:read`、`tenant:write`
-   `identity:map`
-   `subscription:read`
-   `entitlement:read`
-   `wallet:read`
-   `credit:reserve`
-   `credit:release`
-   `usage:write`
-   `settlement:read`
-   `order:read`
-   `webhook:manage`（仅在确有需要时开放）

V1 可以先按产品级权限集合配置，不必一开始实现复杂的细粒度
RBAC，但接口层必须保留 scope 校验。

------------------------------------------------------------------------

## 3. 基础协议

### 3.1 API 地址

生产环境示例：

``` text
https://lsa.example.com/api/v1
```

测试环境使用独立域名、独立凭证和独立数据空间。测试凭证不得访问生产环境。

### 3.2 请求格式

-   `Content-Type: application/json`
-   `Accept: application/json`
-   字符编码：UTF-8
-   请求方法：GET 查询；POST 创建或执行动作；PATCH 局部更新；DELETE
    仅用于允许删除的非财务配置资源。

### 3.3 统一请求头

  Header            必填         说明
  ----------------- ------------ -----------------------
  Authorization     是           产品服务端认证信息
  X-LSA-Key-Id      是           产品凭证标识
  X-LSA-Timestamp   是           Unix 时间戳，秒
  X-LSA-Nonce       是           随机字符串，防重放
  X-LSA-Signature   是           HMAC 请求签名
  X-Request-Id      建议         本次 HTTP 请求唯一 ID
  Idempotency-Key   写操作必填   客户端生成的幂等键

V1 已确认采用 HMAC-SHA256 作为唯一产品服务端认证方式。`Authorization` 使用 `LSA-HMAC` 方案标识，凭证由 `X-LSA-Key-Id` 定位；签名字段以本节定义为准。不得将长期 Secret 下发至浏览器、移动端或其他不可信客户端。

### 3.4 请求签名

签名原文建议采用以下固定顺序：

``` text
HTTP_METHOD
REQUEST_PATH
QUERY_STRING
TIMESTAMP
NONCE
SHA256_HEX(REQUEST_BODY)
```

各字段以换行符 `\n` 连接，再使用产品 Secret 计算
HMAC-SHA256，结果转为小写十六进制字符串。

示例伪代码：

``` text
body_hash = SHA256(raw_request_body)
canonical = METHOD + "\n"
          + PATH + "\n"
          + canonical_query + "\n"
          + timestamp + "\n"
          + nonce + "\n"
          + body_hash

signature = HEX(HMAC_SHA256(secret, canonical))
```

实施要求：

1.  必须使用原始请求 Body 字节计算摘要，不得先解析再重新序列化。
2.  Query 参数必须按键名排序后规范化；重复参数的处理规则必须固定。
3.  服务端验证时间戳偏差，建议默认允许 ±300 秒。
4.  `key_id + nonce` 在有效窗口内不得重复使用；可用 Redis
    设置短期防重放记录。
5.  Secret 不明文存储；凭证创建或轮换时仅展示一次。
6.  签名比较使用恒定时间比较函数。
7.  Secret 轮换应支持短暂双凭证过渡，完成后吊销旧凭证。

V1 不提供 OAuth2 Client Credentials、API Key-only 或 Bearer-only 作为并行产品认证模式。未来若增加其他认证方式，应通过新版本明确引入，不得弱化 V1 的产品身份、scope、租户映射和幂等校验。

### 3.5 统一响应结构

成功响应：

``` json
{
  "success": true,
  "code": "OK",
  "message": "success",
  "data": {},
  "request_id": "req_01J..."
}
```

失败响应：

``` json
{
  "success": false,
  "code": "INSUFFICIENT_CREDITS",
  "message": "可用积分不足",
  "data": {
    "available_credits": 80,
    "required_credits": 100
  },
  "request_id": "req_01J..."
}
```

字段说明：

  字段         类型                说明
  ------------ ------------------- --------------------------------
  success      boolean             本次 API 处理是否成功
  code         string              稳定的业务错误码
  message      string              可读提示，不应作为程序判断依据
  data         object/array/null   返回数据
  request_id   string              LSA 生成或透传的请求追踪 ID

### 3.6 HTTP 状态码

    HTTP 用途
  ------ ---------------------------------
     200 查询或动作成功
     201 资源创建成功
     202 已受理，异步处理
     400 请求格式错误
     401 缺少凭证、签名无效或凭证失效
     403 产品或凭证无权执行
     404 资源不存在或不属于当前产品/租户
     409 幂等冲突、状态冲突或资源重复
     422 参数校验失败或业务规则不满足
     429 请求频率超限
     500 LSA 内部错误
     503 LSA 暂时不可用

不得通过返回 200 并在 Body 中伪装成功的方式表达系统错误。

------------------------------------------------------------------------

## 4. 身份与租户映射 API

### 4.1 创建或关联商业化租户

`POST /tenants`

用途：产品首次为自己的客户建立 LSA
商业化租户，或将产品内部租户关联到已有 LSA 租户。

请求：

``` json
{
  "external_tenant_id": "store_group_10001",
  "external_tenant_code": "GROUP10001",
  "tenant_name": "示例汽车销售集团",
  "contact_name": "张先生",
  "contact_phone": "13800000000"
}
```

响应：

``` json
{
  "tenant_id": "01J...",
  "external_tenant_id": "store_group_10001",
  "product_id": "01J...",
  "mapping_status": "ACTIVE",
  "created": true
}
```

规则：

-   LSA 根据已认证凭证确定 `product_id`，请求 Body
    不允许指定或覆盖产品身份。
-   `external_tenant_id` 在同一产品内必须唯一。
-   同一个产品外部租户重复提交时，应返回已有映射，不能重复创建租户。
-   将外部租户绑定到已有 LSA 租户属于敏感操作，必须有授权校验和审计。
-   不允许仅凭客户端传入一个 LSA `tenant_id` 就建立映射。

### 4.2 查询租户映射

`GET /tenants/by-external-id/{external_tenant_id}`

响应：

``` json
{
  "tenant_id": "01J...",
  "external_tenant_id": "store_group_10001",
  "tenant_name": "示例汽车销售集团",
  "status": "ACTIVE"
}
```

### 4.3 查询租户详情

`GET /tenants/{tenant_id}`

仅返回当前产品有权访问的商业化租户信息。不得返回其他产品的租户映射或数据。

### 4.4 创建或关联产品用户映射

`POST /identity/user-mappings`

请求：

``` json
{
  "tenant_id": "01J...",
  "external_user_id": "employee_20001",
  "display_name": "销售顾问",
  "email": null,
  "phone": null
}
```

响应：

``` json
{
  "mapping_id": "01J...",
  "user_id": "01J...",
  "tenant_id": "01J...",
  "external_user_id": "employee_20001",
  "status": "ACTIVE"
}
```

规则：

-   `tenant_id` 必须是当前产品已建立映射的租户。
-   产品用户 ID 在产品和租户范围内必须唯一。
-   LSA 用户可关联多个产品身份，但不能因外部用户 ID
    相同就自动认定为同一个自然人。
-   `display_name` 等资料仅用于商业化记录展示，不取代产品自身用户资料。
-   用户映射不代表授予该用户 LSA 管理后台登录权限。

### 4.5 查询用户映射

`GET /identity/user-mappings/by-external-id/{external_user_id}?tenant_id={tenant_id}`

返回当前产品和指定租户范围内的映射。

------------------------------------------------------------------------

## 5. 套餐、订阅与权益 API

### 5.1 查询产品可售套餐

`GET /products/current/plans`

可选参数：

-   `billing_cycle`
-   `status`
-   `page`
-   `per_page`

返回当前认证产品适用的套餐目录和对外展示价格。不得返回其他产品专属套餐。

### 5.2 查询租户订阅

`GET /tenants/{tenant_id}/subscription`

响应：

``` json
{
  "subscription_id": "01J...",
  "product_id": "01J...",
  "plan_code": "PRO_MONTHLY",
  "plan_name": "专业版",
  "status": "ACTIVE",
  "starts_at": "2026-11-01T00:00:00Z",
  "current_period_start": "2026-11-01T00:00:00Z",
  "current_period_end": "2026-12-01T00:00:00Z",
  "auto_renew": false
}
```

若没有订阅，返回
`data.subscription = null`，不要把"无订阅"当成系统异常。

### 5.3 查询权益列表

`GET /tenants/{tenant_id}/entitlements`

响应：

``` json
{
  "subscription_status": "ACTIVE",
  "items": [
    {
      "code": "ai_followup",
      "type": "BOOLEAN",
      "enabled": true
    },
    {
      "code": "monthly_ai_calls",
      "type": "QUOTA",
      "limit": 2000,
      "used": 356,
      "remaining": 1644,
      "period": "MONTH"
    }
  ]
}
```

### 5.4 检查单项权益

`POST /entitlements/check`

请求：

``` json
{
  "tenant_id": "01J...",
  "entitlement_code": "ai_followup",
  "quantity": 1
}
```

响应：

``` json
{
  "allowed": true,
  "code": "ALLOWED",
  "limit": 2000,
  "used": 356,
  "remaining": 1644,
  "period_end": "2026-12-01T00:00:00Z"
}
```

注意：

-   权益检查是查询判断，不等于额度占用。
-   对需要严格防止超额的次数型权益，后续应增加"额度预占/确认/释放"接口，不能仅依赖先检查再执行。
-   积分消费必须走积分预扣接口，不能以权益检查代替。

------------------------------------------------------------------------

## 6. 积分账户 API

### 6.1 查询积分余额

`GET /tenants/{tenant_id}/wallet`

响应：

``` json
{
  "wallet_id": "01J...",
  "tenant_id": "01J...",
  "product_id": "01J...",
  "total_balance": 3500,
  "frozen_balance": 100,
  "available_balance": 3400,
  "status": "ACTIVE"
}
```

V1 的钱包唯一范围为 `tenant_id + product_id`。产品 A
的钱包不能查询、使用或转移产品 B 的积分。

### 6.2 查询积分批次

`GET /tenants/{tenant_id}/wallet/lots`

用途：查询当前产品钱包中不同来源的积分批次，供产品账单页展示充值、套餐和赠送积分及其有效期。

可选参数：`source_type`、`status`、`expires_before`、`page`、`per_page`。

响应字段建议：

```json
{
  "items": [
    {
      "lot_id": "01J...",
      "source_type": "PURCHASED",
      "granted_credits": 10000,
      "remaining_credits": 8200,
      "frozen_credits": 100,
      "effective_at": "2026-11-01T00:00:00Z",
      "expires_at": null,
      "status": "ACTIVE",
      "source_reference": "ORD202611010001"
    }
  ]
}
```

`source_type`：`PURCHASED`（充值购买）、`SUBSCRIPTION`（套餐发放）、`GIFT`（运营赠送）、`ADJUSTMENT`（后台调整）。批次查询只读；产品不能自行创建、修改或延长积分批次。

### 6.3 申请积分预扣

`POST /credits/reservations`

请求：

``` json
{
  "tenant_id": "01J...",
  "external_user_id": "employee_20001",
  "request_id": "chice_followup_20261123_000001",
  "feature_code": "followup_strategy",
  "estimated_credits": 120,
  "metadata": {
    "business_record_id": "customer_record_90001"
  }
}
```

响应：

``` json
{
  "reservation_id": "01J...",
  "reservation_no": "RSV202611230001",
  "request_id": "chice_followup_20261123_000001",
  "reserved_credits": 120,
  "available_balance": 3380,
  "status": "RESERVED",
  "expires_at": "2026-11-23T10:10:00Z"
}
```

规则：

1.  `product_id` 由认证凭证确定，不接受客户端覆盖。
2.  LSA 根据租户映射找到钱包。
3.  LSA 校验订阅状态、钱包状态和可用余额。
4.  `estimated_credits` 仅用于预扣，不是最终扣费金额。
5.  预扣成功后冻结积分，写入账本和 reservation。
6.  同一个 `product_id + tenant_id + request_id` 重复请求，返回原
    reservation，不重复冻结。
7.  同一幂等键的请求内容不同，返回 `IDEMPOTENCY_CONFLICT`。
8.  预扣额度由产品根据业务估算；LSA 仍负责最终计价。
9.  预扣时，LSA 按积分批次分配冻结额度，优先冻结最早到期的有效批次；分配明细必须可追溯。
10. 预扣过期不代表 AI 请求失败，过期处理必须核实产品请求状态。
11. 实际消费超过原预扣额度时，不允许直接扣减未冻结余额或形成负余额，必须先走补充预扣。

### 6.4 查询预扣状态

`GET /credits/reservations/{reservation_id}`

响应：

``` json
{
  "reservation_id": "01J...",
  "request_id": "chice_followup_20261123_000001",
  "reserved_credits": 120,
  "status": "RESERVED",
  "settled_at": null
}
```

只允许当前产品和对应租户查询。

### 6.5 补充预扣额度

`POST /credits/reservations/{reservation_id}/top-up`

请求头：必须携带 `Idempotency-Key`；同一 reservation 的每次补充动作均使用独立幂等键，网络重试沿用原键。

用途：当 LSA 根据已上报用量计算出的应结算积分高于当前 reservation 的冻结积分时，产品申请补充冻结差额。该接口只增加冻结额度，不代表最终扣费。

请求：

```json
{
  "tenant_id": "01J...",
  "request_id": "chice_followup_20261123_000001",
  "additional_credits": 40,
  "reason": "ACTUAL_USAGE_EXCEEDS_RESERVED"
}
```

响应：

```json
{
  "reservation_id": "01J...",
  "previous_reserved_credits": 120,
  "additional_reserved_credits": 40,
  "reserved_credits": 160,
  "available_balance": 3240,
  "status": "RESERVED"
}
```

规则：

1.  仅允许对当前产品、当前租户拥有且尚未最终结算/释放的 reservation 补充预扣；允许 `RESERVED` 和 `AWAITING_TOPUP` 状态。
2.  `additional_credits` 必须为正整数；LSA 校验钱包可用余额、产品/业务配置的单次累计预扣上限及补充次数上限。
3.  补充成功后，LSA 按积分批次分配并冻结新增额度，写入 reservation 分配明细和不可变账本。
4.  可用余额不足时返回 `INSUFFICIENT_CREDITS`，不允许部分冻结、不允许负余额；reservation 进入 `AWAITING_TOPUP`（待补充预扣）状态，保留已接收用量和计价结果，返回可用余额和所需差额供产品处理。
5.  `additional_credits` 必须与 LSA 最近一次结算试算返回的 `required_additional_credits` 一致；不接受产品自行提高或降低差额。若试算结果已变化，必须重新提交结算试算并使用最新差额。
6.  同一 reservation 的补充预扣必须支持幂等；重复请求返回原结果，不得重复冻结。
7.  补充预扣的具体上限和次数由 LSA 管理端配置，V1 不将示例数值写死在代码中。
8.  不允许通过客户端传入的最终积分、模型成本或单价决定补充额度；LSA 根据自身计价结果确定应补差额。

### 6.6 主动释放预扣

`POST /credits/reservations/{reservation_id}/release`

请求：

``` json
{
  "reason": "AI_REQUEST_FAILED",
  "external_status": "FAILED"
}
```

规则：

-   仅未结算 reservation 可以释放。
-   已结算记录不能通过 release 撤销。
-   重复释放应返回当前结果，不得重复增加可用积分。
-   产品应先确认 AI 请求确实未产生需计费的用量。
-   如果请求结果未知，先查询产品侧 AI
    任务状态，不得因为网络超时就直接释放。

### 6.7 查询积分流水

`GET /tenants/{tenant_id}/wallet/ledger`

可选参数：

-   `entry_type`
-   `business_type`
-   `start_time`
-   `end_time`
-   `page`
-   `per_page`

只返回当前产品钱包流水。流水只读，不提供修改或删除 API。

------------------------------------------------------------------------

## 7. AI 用量上报与积分结算 API

### 7.1 用量与结算模型

V1 建议采用：

-   一个产品业务 `request_id` 对应一个 reservation。
-   一个 reservation 可以关联多个 usage event，以支持一个业务请求调用多个模型。
-   一个 reservation 只能对应一个最终 settlement；不按单条模型调用分别结算。
-   usage event 通过唯一 `usage_event_id` / `event_seq` 幂等接收，并在最终结算后锁定。
-   产品上报每个模型调用的真实用量。
-   产品确认本次业务请求的用量已经完整后，调用结算接口。
-   LSA 汇总该 reservation 下的全部有效 usage
    events，按规则版本计算一次最终结算。
-   一个 reservation 只能成功结算一次。
-   结算时扣除实际积分，并释放剩余冻结积分。

不要在每个 usage event
到达时立即独立释放剩余预扣额度，否则多模型调用会出现提前释放、后续用量无法结算的问题。

### 7.2 上报单条用量事件

`POST /usage/events`

请求：

``` json
{
  "tenant_id": "01J...",
  "request_id": "chice_followup_20261123_000001",
  "event_seq": 1,
  "feature_code": "followup_strategy",
  "reservation_id": "01J...",
  "external_user_id": "employee_20001",
  "model_code": "deepseek-chat",
  "usage_status": "SUCCEEDED",
  "usage": {
    "input_tokens": 2800,
    "output_tokens": 650,
    "image_count": 0,
    "video_seconds": "0.0000",
    "call_count": 1
  },
  "provider_request_id": "provider_req_abc123",
  "occurred_at": "2026-11-23T10:02:30Z",
  "metadata": {
    "business_record_id": "customer_record_90001"
  }
}
```

响应：

``` json
{
  "usage_event_id": "01J...",
  "event_no": "USE202611230001",
  "request_id": "chice_followup_20261123_000001",
  "event_seq": 1,
  "status": "ACCEPTED"
}
```

规则：

1.  `product_id` 从认证凭证确定。
2.  `tenant_id` 必须属于当前产品。
3.  `reservation_id` 必须属于当前产品、当前租户，且与 `request_id`
    一致。
4.  `model_code` 必须能映射到 LSA 已配置的模型目录；未知模型返回
    `MODEL_NOT_CONFIGURED`。
5.  用量字段必须非负；不适用的用量字段传 0。
6.  Token、图片数和调用数使用整数；视频秒数使用十进制字符串。
7.  `event_seq` 在同一个产品、租户、请求范围内唯一。
8.  重复事件返回已有事件；同一事件序号但内容不同返回幂等冲突。
9.  `usage_status=FAILED` 是否计费由 LSA
    计价策略决定；不能简单假设失败调用一定免费。
10. LSA 保存原始用量和接收时间，便于审计。

### 7.3 查询业务请求用量

`GET /usage/requests/{request_id}`

返回该请求下所有已接收事件、处理状态和是否已结算。只允许当前产品和租户访问。

### 7.4 完成并提交结算

`POST /credits/reservations/{reservation_id}/settle`

请求：

``` json
{
  "tenant_id": "01J...",
  "request_id": "chice_followup_20261123_000001",
  "final": true
}
```

若当前冻结额度不足，接口返回 HTTP 409，业务码为 `RESERVATION_INSUFFICIENT`，示例：

```json
{
  "success": false,
  "code": "RESERVATION_INSUFFICIENT",
  "message": "冻结积分不足，需要补充预扣",
  "data": {
    "reservation_id": "01J...",
    "reserved_credits": 120,
    "actual_credits": 160,
    "required_additional_credits": 40,
    "available_balance": 300
  }
}
```

此时不创建最终 settlement，不扣减积分；reservation 进入 `AWAITING_TOPUP`。产品调用 top-up 成功后，使用原 reservation 再次提交 settle。

成功响应：

``` json
{
  "settlement_id": "01J...",
  "settlement_no": "SET202611230001",
  "reservation_id": "01J...",
  "reserved_credits": 120,
  "actual_credits": 86,
  "released_credits": 34,
  "wallet": {
    "total_balance": 3414,
    "frozen_balance": 0,
    "available_balance": 3414
  },
  "status": "SETTLED"
}
```

规则：

-   产品调用 `final=true` 表示该业务请求的用量事件已全部上报；LSA 以该 reservation 下已成功接收的全部 usage events 作为结算集合，不要求客户端自行维护并传入完整事件 ID 列表。
-   LSA 不接受产品传入 `actual_credits`、`model_cost` 或最终单价。
-   LSA 从自身生效中的模型价格版本和积分规则版本计算成本及积分。
-   结算时保存模型价格版本、积分规则版本、原始用量、计价过程和结果快照。
-   若 LSA 计算的实际积分超过当前冻结额度，结算不得直接扣款；返回 `RESERVATION_INSUFFICIENT`，同时返回 `required_additional_credits`、`reserved_credits` 和 `actual_credits`。产品随后调用补充预扣接口，补充成功后使用原 reservation 幂等提交结算。
-   若补充预扣因余额不足失败，reservation 不得被标记为已结算；LSA 保留已接收 usage events、计价结果和异常状态，产品可引导客户充值或由平台按规则处理。禁止负余额和静默免单。
-   一次 reservation 只能有一个最终成功结算结果。
-   同一结算请求重复提交，返回原结算结果。
-   `final=true` 表示产品确认本次请求的用量已经完整；结算成功后不再接受新增用量事件。
-   结算成功后，所有关联 usage events 进入锁定状态；纠错必须通过冲正或补充账务记录处理，不得修改原始事件。
-   若业务确实需要迟到用量，必须走补充结算/差额调整的专门流程，不得悄悄修改原结算。

### 7.5 查询结算结果

`GET /settlements/{settlement_id}`

返回预扣积分、实际扣除、释放积分、模型成本、规则版本和结算状态。产品只能查询本产品租户的结算记录。

### 7.6 结算计算规则

以预扣 120 积分、最终计算 86 积分为例：

  操作            总余额变化   冻结余额变化
  ------------- ------------ --------------
  预扣 120                 0           +120
  最终消费 86            -86            -86
  释放剩余 34              0            -34
  合计                   -86              0

必须满足：

``` text
reserved_credits = actual_credits + released_credits
```

钱包余额更新、积分批次扣减、账本写入、结算记录创建和 reservation 状态变更必须在同一个数据库事务中完成。

若 `actual_credits > reserved_credits`，上述最终结算事务不得执行扣款；先返回差额，待补充预扣成功后再重新提交结算。补充预扣后，最终等式以累计冻结额度为准：`total_reserved_credits = actual_credits + released_credits`。

------------------------------------------------------------------------

## 8. 订单、充值与退款 API

### 8.1 创建订单

`POST /orders`

请求：

``` json
{
  "tenant_id": "01J...",
  "order_type": "RECHARGE",
  "items": [
    {
      "item_type": "CREDIT_PACKAGE",
      "item_code": "CREDIT_5000",
      "quantity": 1
    }
  ],
  "return_url": "https://product.example.com/billing/result"
}
```

响应：

``` json
{
  "order_id": "01J...",
  "order_no": "ORD202611230001",
  "status": "PENDING_PAYMENT",
  "total_amount_minor": 9900,
  "currency": "CNY",
  "payment_required": true
}
```

规则：

-   订单价格以 LSA 服务端商品配置为准，不接受客户端指定单价或应付金额。
-   订单保存商品、套餐或积分包的名称、价格和权益快照。
-   幂等键必填。
-   `return_url` 必须匹配已登记的产品域名白名单，不能成为任意跳转入口。
-   订单创建与支付渠道调用应通过明确的状态机处理，避免支付请求重复创建。

### 8.2 查询订单

`GET /orders/{order_id}`

只返回当前产品和租户的订单。

### 8.3 获取支付参数

`POST /orders/{order_id}/payment`

响应根据支付渠道返回支付参数或收银台 URL。敏感支付参数不得写入普通日志。

### 8.4 支付结果通知

支付渠道回调由 LSA 服务端接收，不由产品伪造支付成功结果。

支付成功后：

1.  LSA 验证支付渠道签名。
2.  校验商户订单号、金额、币种和支付状态。
3.  以第三方交易号和订单状态防止重复处理。
4.  更新支付交易和订单状态。
5.  根据订单商品开通订阅或充值积分。
6.  在同一业务事务中写入必要账本和 Outbox 事件。
7.  通过 Webhook 通知产品。

产品应以 LSA 的订单查询结果为准，不应仅根据浏览器跳转结果判断付款成功。

### 8.5 查询充值结果

`GET /orders/{order_id}/recharge-result`

返回充值积分数量、钱包 ID、入账状态和关联账本流水编号。

### 8.6 积分入账批次与有效期规则

V1 统一钱包、统一账本，但每次积分发放必须形成独立积分批次（credit lot），来源至少区分：

- `PURCHASED`：客户付费购买的充值积分。
- `SUBSCRIPTION`：订阅套餐按周期发放的积分。
- `GIFT`：平台活动、拉新或运营赠送积分。
- `ADJUSTMENT`：经授权的后台人工调整积分。

每个批次至少保存：批次 ID、钱包 ID、来源类型、来源业务单据、发放积分、剩余可用积分、冻结积分、生效时间、到期时间、批次状态和创建时间。发放数量、来源和有效期必须保存快照，后续商品或套餐规则变化不得改变已发放批次。

有效期规则：

1. 充值积分、套餐积分、赠送积分均支持独立配置有效期；具体期限由商品、套餐或赠送活动规则决定，不在 API 中写死统一天数。
2. `expires_at=null` 表示该批次不设置到期时间；是否允许充值积分永久有效由对应商品规则决定。
3. 套餐积分按订阅周期发放，批次到期时间按该周期的权益规则生成；续订后创建新批次，不直接覆盖旧批次。
4. 赠送积分必须明确有效期或明确配置为不过期，不允许缺省后由产品自行推断。
5. 积分扣减按 FEFO（最早到期优先）分配；无到期时间的批次排在有到期时间批次之后。同到期时间按批次创建时间排序。
6. 预扣时冻结具体积分批次及各批次数量；结算时从原冻结批次扣除，释放时退回原批次。若释放时批次已过期，释放数量不得重新变为可用积分，应按过期规则记账。
7. 到期处理必须保留账本记录；不得物理删除过期积分或改写历史发放记录。
8. 退款、撤销和人工调整必须关联原订单/批次并生成反向或调整流水，不得直接修改历史账本。

产品可通过钱包余额、积分批次和积分流水接口查询信息，但不得自行发放积分、修改有效期或执行跨产品转移。套餐积分由 LSA 订阅周期任务发放；充值积分由 LSA 支付成功流程发放；赠送及人工调整由 LSA 授权运营后台或专用受控接口执行。

### 8.7 申请退款

`POST /orders/{order_id}/refunds`

请求：

``` json
{
  "amount_minor": 9900,
  "reason": "CUSTOMER_REQUEST"
}
```

规则：

-   是否允许产品服务端申请退款由 scope
    决定；默认建议仅允许查询订单，退款由 LSA 后台或专用授权接口发起。
-   退款金额不得超过可退金额。
-   支付退款与积分退回是两个关联但独立的动作。
-   如果已消费充值积分，必须按退款政策判断可退金额和可退积分。
-   退款成功后新增反向账本记录，不修改历史流水。
-   所有退款操作必须记录操作者、原因、原支付交易和关联积分流水。

------------------------------------------------------------------------

## 9. Webhook 事件规范

### 9.1 事件类型

V1 建议支持：

  事件                           说明
  ------------------------------ --------------
  `subscription.created`         订阅创建
  `subscription.updated`         订阅变更
  `subscription.expired`         订阅到期
  `subscription.canceled`        订阅取消
  `entitlement.updated`          权益变更
  `wallet.credited`              积分入账
  `wallet.adjusted`              积分调整
  `credit.reservation.expired`   预扣过期
  `credit.settled`               积分结算完成
  `order.paid`                   订单支付成功
  `order.refunded`               订单退款完成

Webhook 是通知，不是唯一事实来源。产品收到通知后，必要时应调用 LSA
查询接口确认当前状态。

### 9.2 Webhook 请求体

``` json
{
  "event_id": "01J...",
  "event_type": "credit.settled",
  "created_at": "2026-11-23T10:03:00Z",
  "product_id": "01J...",
  "tenant_id": "01J...",
  "data": {
    "reservation_id": "01J...",
    "settlement_id": "01J...",
    "request_id": "chice_followup_20261123_000001",
    "actual_credits": 86,
    "released_credits": 34
  }
}
```

### 9.3 Webhook 签名

建议 Header：

-   `X-LSA-Event-Id`
-   `X-LSA-Timestamp`
-   `X-LSA-Signature`

签名原文：

``` text
TIMESTAMP + "." + SHA256_HEX(RAW_BODY)
```

使用该 Endpoint 对应的 Webhook Secret 计算
HMAC-SHA256。接收方应验证签名和时间窗口，并对 `event_id` 去重。

### 9.4 重试与投递

-   产品接收成功后返回 2xx。
-   非 2xx 或网络超时视为投递失败。
-   使用指数退避重试，并设置最大重试次数和最长投递期限。
-   同一事件可能被投递多次，产品必须按 `event_id` 幂等消费。
-   LSA 后台应提供失败投递查询和人工重试能力。
-   Webhook 不应包含 Secret、完整支付敏感数据或不必要的个人信息。

------------------------------------------------------------------------

## 10. 幂等、并发与一致性

### 10.1 必须支持幂等的接口

  接口            幂等依据
  --------------- -------------------------------------------------
  创建/关联租户   product_id + external_tenant_id
  创建用户映射    product_id + tenant_id + external_user_id
  创建订单        product_id + tenant_id + Idempotency-Key
  创建积分预扣    product_id + tenant_id + request_id
  上报用量事件    product_id + tenant_id + request_id + event_seq
  释放预扣        reservation_id + action
  提交结算        reservation_id
  支付回调        provider + provider_transaction_id
  退款            refund_no / Idempotency-Key

### 10.2 幂等处理规则

-   同一幂等键、同一请求内容：返回第一次执行的结果。
-   同一幂等键、不同请求内容：返回 `IDEMPOTENCY_CONFLICT`。
-   幂等记录应保存请求摘要、处理状态、响应结果和有效期。
-   账务类操作的幂等记录应长期保留或保留可追溯业务唯一键，不能仅依赖短期缓存。

### 10.3 积分并发控制

积分预扣和结算应使用数据库事务，并锁定钱包行：

1.  开启事务。
2.  `SELECT ... FOR UPDATE` 锁定钱包。
3.  校验钱包状态和可用余额。
4.  更新余额及冻结余额。
5.  写入不可变账本。
6.  创建或更新 reservation / settlement。
7.  写入 Outbox 事件。
8.  提交事务。

Redis 锁可作为辅助，不能替代数据库事务和行锁。

### 10.4 网络超时与未知结果

产品调用预扣、结算等接口超时后，不得直接换一个新 request_id 重试。

正确流程：

1.  使用原幂等键重试，或查询原业务状态。
2.  根据 LSA 返回的 reservation / settlement 状态继续处理。
3.  不重复执行 AI 业务调用，除非产品侧能确认此前调用没有发生。
4.  对状态未知的 AI 任务保留对账能力。
5.  通过定时任务扫描长时间未结算 reservation，并与产品侧任务状态核对。

### 10.5 Outbox 与异步通知

业务事务中写入 Outbox；后台 Worker 异步投递
Webhook。不能先提交业务事务，再依赖一个不可靠的进程发送通知。

------------------------------------------------------------------------

## 11. 错误码规范

  -----------------------------------------------------------------------------------------------------------
  错误码                                           HTTP 说明                         产品建议处理
  ------------------------------- --------------------- ---------------------------- ------------------------
  `INVALID_ARGUMENT`                                422 参数格式或取值错误           修正请求

  `UNAUTHENTICATED`                                 401 未认证或签名错误             检查凭证和签名

  `CREDENTIAL_EXPIRED`                              401 产品凭证过期                 轮换凭证

  `CREDENTIAL_REVOKED`                              401 凭证已吊销                   更新凭证

  `PERMISSION_DENIED`                               403 缺少接口权限                 检查 scope

  `PRODUCT_DISABLED`                                403 产品已停用                   联系平台管理员

  `TENANT_NOT_FOUND`                                404 租户映射不存在               先建立映射

  `TENANT_PRODUCT_MISMATCH`                         403 租户不属于当前产品           检查映射

  `USER_MAPPING_NOT_FOUND`                          404 用户映射不存在               建立或修复映射

  `SUBSCRIPTION_NOT_FOUND`                          404 无订阅                       引导开通

  `SUBSCRIPTION_INACTIVE`                           403 订阅不可用                   检查续费或状态

  `ENTITLEMENT_DENIED`                              403 无对应权益                   按套餐规则处理

  `WALLET_NOT_FOUND`                                404 钱包不存在                   检查产品租户开通流程

  `WALLET_DISABLED`                                 403 钱包被冻结或停用             联系管理员

  `INSUFFICIENT_CREDITS`                            422 可用积分不足                 提示充值或购买

  `RESERVATION_NOT_FOUND`                           404 预扣记录不存在               检查 request_id

  `RESERVATION_EXPIRED`                             409 预扣已过期                   查询业务状态并重新处理

  `RESERVATION_ALREADY_SETTLED`                     409 预扣已结算                   查询原结算结果

  `RESERVATION_INSUFFICIENT`                        409 冻结额度不足以覆盖实际费用   先补充预扣，再使用原 reservation 结算

  `RESERVATION_TOPUP_LIMIT_EXCEEDED`                409 超出补充预扣上限或次数       引导充值或转人工处理

  `CREDIT_LOT_EXPIRED`                              409 积分批次已过期               查询有效积分批次

  `CREDIT_LOT_NOT_FOUND`                            404 积分批次不存在               检查批次来源与钱包归属

  `USAGE_EVENT_DUPLICATE`                           409 用量事件重复且内容不一致     检查 event_seq

  `MODEL_NOT_CONFIGURED`                            422 模型未配置计价               联系 LSA 管理员

  `PRICING_RULE_NOT_FOUND`                          422 找不到有效积分规则           联系 LSA 管理员

  `IDEMPOTENCY_CONFLICT`                            409 幂等键对应不同请求内容       使用正确业务键

  `ORDER_NOT_PAYABLE`                               409 订单当前不可支付             查询订单状态

  `REFUND_NOT_ALLOWED`                              409 当前订单不允许退款           查询退款政策

  `RATE_LIMITED`                                    429 请求过于频繁                 按 Retry-After 重试

  `INTERNAL_ERROR`                                  500 LSA 内部错误                 使用原幂等键重试

  `SERVICE_UNAVAILABLE`                             503 服务暂时不可用               退避重试并查询状态
  -----------------------------------------------------------------------------------------------------------

错误码是稳定的程序接口；`message`
可调整文案，不应被产品代码用于分支判断。

------------------------------------------------------------------------

## 12. 分页、排序与过滤规范

列表接口统一采用：

``` text
?page=1&per_page=20
```

响应示例：

``` json
{
  "items": [],
  "pagination": {
    "page": 1,
    "per_page": 20,
    "total": 0,
    "last_page": 1
  }
}
```

要求：

-   `per_page` 设置上限，建议最大 100。
-   默认按创建时间倒序。
-   只允许白名单字段排序，禁止直接把用户输入拼接进 SQL。
-   时间范围采用 `start_time`、`end_time`，统一按 UTC 解释。
-   所有列表查询都必须自动附加当前产品和租户权限范围。

------------------------------------------------------------------------

## 13. 安全要求

1.  产品 Secret 只用于服务端，禁止下发浏览器、小程序或移动端。
2.  全部 API 使用 HTTPS。
3.  HMAC 验签、时间戳、Nonce 和请求 Body 摘要必须完整验证。
4.  产品凭证应支持创建、轮换、吊销和环境隔离。
5.  对租户、用户、订阅、钱包、预扣、用量和结算执行服务端归属校验。
6.  不信任客户端传入的 `product_id`、最终积分、模型成本和支付成功状态。
7.  敏感字段脱敏，不在日志中记录 Secret、完整支付凭证或模型 API Key。
8.  关键账务接口进行限流和异常告警。
9.  后台人工调整积分必须记录操作者、原因、前后余额和对应账本。
10. Webhook 使用独立 Secret，并支持轮换。
11. 防止任意 URL 回调和开放重定向；Webhook
    地址及支付跳转地址需做安全校验。
12. 对高风险管理动作增加二次确认或更强身份验证。

------------------------------------------------------------------------

## 14. 建议的 V1 接口清单

  优先级   模块       接口
  -------- ---------- --------------------------------------
  P0       认证       HMAC 产品服务端认证
  P0       租户       创建/关联租户、查询租户映射
  P0       用户映射   创建/查询用户映射
  P0       订阅       查询租户订阅
  P0       权益       查询权益、检查权益
  P0       钱包       查询积分余额
  P0       预扣       创建预扣、查询预扣、补充预扣、释放预扣
  P0       用量       上报用量事件、查询请求用量
  P0       结算       提交结算、查询结算
  P0       Webhook    订阅事件投递、签名、重试
  P1       套餐       查询产品套餐目录
  P1       账单       查询积分批次、查询积分流水
  P1       订单       创建订单、查询订单
  P1       支付       获取支付参数、支付结果查询
  P1       退款       退款申请与退款结果查询（按权限开放）

P0 是产品接入、权益校验和 AI 积分闭环的最小必要集合。P1
可根据首批商业化上线节奏实现。

------------------------------------------------------------------------

## 15. 首批产品接入示例：驰策 AI 客户跟进

### 15.1 首次开通

1.  在 LSA 注册 `chice_ai` 产品。
2.  获取测试环境 `key_id` 和 Secret。
3.  驰策 AI 服务端调用租户创建/关联接口。
4.  LSA 返回 `tenant_id` 和映射结果。
5.  驰策 AI 将 LSA `tenant_id` 与自身租户 ID 建立服务端映射。
6.  用户映射按需创建。
7.  租户在 LSA 开通驰策 AI 套餐。
8.  驰策 AI 查询订阅和权益。

### 15.2 AI 跟进策略生成

1.  驰策 AI 服务端生成稳定 `request_id`。
2.  查询或检查相关权益。
3.  调用积分预扣接口，例如预扣 120 积分。
4.  LSA 按 FEFO 规则冻结该产品钱包中的 120 积分，并记录冻结批次分配。
5.  驰策 AI 使用自身配置的 DeepSeek API Key 调用模型，可在同一业务请求内进行多次模型调用。
6.  驰策 AI 采集真实输入 Token、输出 Token 和模型标识。
7.  驰策 AI 上报 usage event。
8.  驰策 AI 确认本次业务请求全部模型调用完成。
9.  调用 settle 接口。
10. LSA 按当时生效的模型价格和驰策 AI 积分规则计算实际积分。
11. 若实际积分不超过冻结额度，LSA 扣除实际积分、释放多余冻结积分；若超过，产品先调用补充预扣接口，补充成功后再提交原 reservation 结算。
12. LSA 按各积分批次原分配扣减/释放，并通过 Webhook 通知驰策 AI 结算结果。

### 15.3 异常处理

-   预扣接口超时：使用原 `request_id` 查询或幂等重试。
-   AI 调用失败且确认无计费用量：释放 reservation。
-   AI 调用超时、状态未知：先查询产品侧任务状态，不立即释放。
-   用量上报超时：使用相同 `event_seq` 和原请求内容重试。
-   结算接口超时：查询原 reservation / settlement，不新建业务请求。
-   LSA 暂时不可用：产品可按业务风险选择拒绝 AI
    调用或进入待处理队列；不得绕过 LSA 自行扣减最终积分。

------------------------------------------------------------------------

## 16. 数据库设计需要同步修订的事项

API 规范暴露出数据库草案中需要在正式 Migration 前进一步明确的点：

1.  `settlements` 建议以 `reservation_id` 作为唯一结算主体；一个
    reservation 汇总多个 usage events，完整明细保存在
    `calculation_snapshot` 或独立结算明细表中。
2.  `usage_events` 应在结算完成后锁定，防止迟到事件改变已结算结果。
3.  `credit_reservations`
    应保存请求内容摘要或预扣参数快照，用于识别相同幂等键的不同请求。
4.  应明确 reservation 的过期扫描、状态未知和人工对账字段。
5.  订单积分包商品需要有明确商品/积分包定义及到账数量快照，不能只依赖通用
    `order_items.item_id`。
6.  支付回调原始数据应脱敏保存，并增加渠道回调事件的去重依据。
7.  API 凭证建议增加 scope、轮换状态、最近使用时间和凭证失效时间。
8.  Webhook Endpoint 应有独立 Secret 版本和轮换机制。
9.  对严格额度权益，需评估增加 entitlement usage / reservation
    表，避免"先检查、后执行"产生超额并发。
10. `product_user_mappings` 的唯一约束应结合租户边界确认，建议至少确保同一产品、同一租户内外部用户 ID 唯一。
11. 增加积分批次表（建议 `credit_lots`）及 reservation 批次分配表（建议 `credit_reservation_allocations`），支持来源、有效期、剩余量、冻结量和 FEFO。
12. 增加补充预扣记录或在 reservation 及账本中保留每次 top-up 的幂等键、申请数量、结果、操作时间和上限校验信息。
13. `credit_lots` 至少需要 `source_type`、`source_reference`、`granted_credits`、`remaining_credits`、`frozen_credits`、`effective_at`、`expires_at`、`status` 等字段；批次扣减与账本写入必须事务化。
14. 结算快照需保存每个 usage event 的模型价格版本、计价规则版本、原始用量、各批次扣减/释放明细及汇总结果。

------------------------------------------------------------------------

## 17. 验收标准

### 17.1 认证与隔离

-   无凭证、错误签名、过期时间戳、Nonce 重放均被拒绝。
-   V1 不接受 API Key-only 或 Bearer-only 方式绕过 HMAC 签名验证。
-   Secret 轮换期间仅允许配置的有效凭证版本通过认证，旧凭证吊销后立即失效。
-   产品 A 凭证不能访问产品 B 的租户、钱包、订阅或结算。
-   产品传入其他租户 ID 时，服务端映射校验失败。
-   Secret 不出现在响应和普通日志中。

### 17.2 订阅与权益

-   无订阅、有效订阅、过期订阅、取消订阅返回正确状态。
-   不同产品的套餐和权益范围正确隔离。
-   产品不能通过修改请求参数获得未购买权益。

### 17.3 积分预扣与结算

-   可用积分足够时预扣成功。
-   可用积分不足时预扣失败且余额不变。
-   相同 request_id 重复预扣不重复冻结。
-   相同幂等键不同请求内容返回冲突。
-   一个 reservation 多个 usage events 能正确汇总结算。
-   结算后实际扣除与释放之和等于原冻结积分。
-   重复结算不重复扣费。
-   结算后用量事件不能被追加或篡改。
-   实际积分超过预扣时，首次结算不产生扣款；补充预扣成功后可用原 reservation 完成结算。
-   补充预扣余额不足、超过上限或重复请求时，不产生重复冻结或负余额。
-   一个 reservation 下多条 usage events 汇总为一个 settlement。
-   并发预扣和补充预扣不会导致余额变成负数。
-   充值、套餐、赠送批次均能保存独立有效期；扣减按 FEFO；过期批次不可消费。
-   reservation 冻结具体批次，结算扣减和释放均能回到原批次分配。
-   模型价格或积分规则调整后，历史结算快照不变化。

### 17.4 订单与支付

-   订单价格由 LSA 服务端计算。
-   重复创建订单不会重复创建相同业务订单。
-   支付回调验签、金额校验和重复回调处理正确。
-   浏览器跳转不能伪造支付成功。
-   退款不能超过可退金额。
-   支付退款与积分退回能够关联追踪。

### 17.5 Webhook

-   事件签名可以正确验证。
-   重复投递不会导致产品重复处理业务。
-   失败投递按退避策略重试。
-   Outbox 事件不会因业务事务成功而丢失。
-   后台可以查询失败事件并人工重试。

------------------------------------------------------------------------

## 18. 当前版本结论与已确认决策

本规范 V1.1 已落实用户确认的四项核心决策：

| 决策 | 最终结论 | V1 约束 |
|---|---|---|
| 产品认证 | HMAC-SHA256 | 唯一产品服务端认证方式；HTTPS、时间戳、Nonce、请求体摘要、密钥轮换和 scope 校验 |
| 预扣超额 | 允许补充预扣 | 必须校验可用余额、累计额度上限和补充次数；不允许负余额；补充失败进入异常处理 |
| 结算粒度 | 一个 reservation 汇总多次模型调用 | 多条 usage events，一次最终 settlement；结算后事件锁定 |
| 积分包 | 支持充值、套餐发放、赠送和有效期 | 统一钱包 + 积分批次 + 不可变账本；FEFO 扣减；V1 不支持跨产品共享 |

V1 核心闭环：

```text
HMAC 产品认证
  → 租户/用户映射
  → 订阅与权益检查
  → 查询产品独立钱包
  → 创建 reservation 并冻结具体积分批次
  → 产品自行调用一个或多个 AI 模型
  → 上报多条 usage events
  → LSA 统一计价
  → 若超额则补充预扣（余额与上限校验）
  → 一个 reservation 最终统一结算
  → 扣除实际消费、释放剩余冻结积分
  → Webhook 通知结果
```

### 18.1 尚待配置或在开发前细化的运营参数

以下事项不改变上述四项已确认决策，但需在数据库设计修订或 Cursor 开发任务书中给出明确默认值/配置项：

1. reservation 默认有效期、过期扫描频率及状态未知时的对账时限。
2. 不同产品/业务功能的单次预扣上限、累计预扣上限和补充预扣次数上限。
3. 模型调用失败、超时但供应商可能已计费时的具体计价策略。
4. 充值积分包、赠送活动和套餐积分的具体有效期配置；不同来源默认规则由 LSA 后台配置。
5. 退款时已消费充值积分、未消费充值积分及赠送积分的具体处理政策。
6. 首批支付渠道、退款发起权限及支付回调细节。
7. 严格次数型权益是否纳入 V1 的额度预占/确认/释放机制。

### 18.2 开发基线

本文档作为 LSA API V1.1 开发基线。正式编码前，应同步修订《LSA 数据库设计》，重点补齐积分批次、批次冻结分配、补充预扣、用量汇总结算和计价快照结构；之后再编写第四份 Cursor 开发任务书。不得将尚待配置的运营参数误认为四项核心决策未确认，也不得擅自将其写死为不可调整的业务常量。
