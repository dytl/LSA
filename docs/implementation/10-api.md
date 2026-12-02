# LSA API 交付说明

本文件为交付索引与关键约定；完整字段、错误码与示例以《第三份：LSA_API接口规范_V1.1.md》为准。

## 1. 基本信息

- Base URL：`https://{host}/api/v1`
- 编码：JSON，`Content-Type: application/json`
- 时间：响应内时间为 ISO 8601（UTC）
- 认证：HMAC-SHA256，详见 [产品接入说明](./10-product-onboarding.md#2-认证hmac-sha256)
- 幂等：写接口支持业务幂等键（`request_id` / `Idempotency-Key`）

## 2. 统一响应

```json
{
  "success": true,
  "code": "OK",
  "message": "success",
  "data": {},
  "request_id": "01HZX..."
}
```

常见错误码：

| code | 含义 |
| --- | --- |
| `UNAUTHENTICATED` | 认证失败（签名、时间戳、nonce） |
| `PRODUCT_DISABLED` / `CREDENTIAL_EXPIRED` / `CREDENTIAL_REVOKED` | 产品或凭证不可用 |
| `INVALID_ARGUMENT` | 参数校验失败 |
| `TENANT_NOT_FOUND` / `TENANT_PRODUCT_MISMATCH` | 租户不存在或跨产品访问 |
| `INSUFFICIENT_CREDITS` | 可用积分不足 |
| `RESERVATION_NOT_FOUND` / `RESERVATION_INSUFFICIENT` | 预扣不存在 / 实际用量超过预扣 |
| `USAGE_EVENT_DUPLICATE` | 重复用量事件 |
| `ORDER_NOT_FOUND` / `ORDER_NOT_PAYABLE` / `REFUND_NOT_ALLOWED` | 订单或退款状态不允许 |
| `SERVICE_UNAVAILABLE` | Redis 等依赖不可用 |

## 3. 接口清单

### 3.1 租户与身份

| 方法 | 路径 | 说明 |
| --- | --- | --- |
| POST | `/tenants` | 开通租户（幂等） |
| GET | `/tenants/{tenant}` | 租户详情 |
| POST | `/identity/user-mappings` | 外部用户映射 |
| GET | `/tenants/{tenant}/wallet` | 钱包余额 |
| GET | `/tenants/{tenant}/plans` | 可订阅套餐 |

### 3.2 订阅

| 方法 | 路径 | 说明 |
| --- | --- | --- |
| POST | `/subscriptions` | 订阅套餐 |
| GET | `/subscriptions/{subscription}` | 订阅详情 |
| POST | `/subscriptions/{subscription}/renew` | 续费 |
| POST | `/subscriptions/{subscription}/cancel` | 取消 |

### 3.3 积分与用量

| 方法 | 路径 | 说明 |
| --- | --- | --- |
| POST | `/credits/reservations` | 创建预扣 |
| GET | `/credits/reservations/{reservation}` | 预扣详情 |
| POST | `/credits/reservations/{reservation}/release` | 释放预扣 |
| POST | `/credits/reservations/{reservation}/top-up` | 补扣 |
| POST | `/credits/reservations/{reservation}/settle` | 结算 |
| POST | `/usage/events` | 用量上报 |

### 3.4 订单与支付

| 方法 | 路径 | 说明 |
| --- | --- | --- |
| POST | `/orders` | 创建订单 |
| GET | `/orders/{order}` | 订单详情 |
| POST | `/orders/{order}/payment` | 发起支付 |
| GET | `/orders/{order}/recharge-result` | 充值结果 |
| POST | `/payments/callbacks/{provider}` | 支付回调（公开） |

## 4. 关键示例

### 4.1 创建预扣

```json
POST /api/v1/credits/reservations
{
  "tenant_id": "01HZX_TENANT",
  "external_user_id": "user_123",
  "request_id": "req_20261202_001",
  "feature_code": "chat_completion",
  "estimated_credits": 100
}
```

重复提交相同 `tenant_id + request_id` 返回同一预扣单。

### 4.2 用量上报

```json
POST /api/v1/usage/events
{
  "tenant_id": "01HZX_TENANT",
  "request_id": "req_20261202_001",
  "event_seq": 1,
  "feature_code": "chat_completion",
  "reservation_id": "01HZX_RESERVATION",
  "model_code": "gpt-4o-mini",
  "usage_status": "SUCCEEDED",
  "usage": { "input_tokens": 1000, "output_tokens": 500 }
}
```

同一预扣下 `event_seq` 唯一。

### 4.3 结算

```json
POST /api/v1/credits/reservations/{reservation}/settle
{
  "tenant_id": "01HZX_TENANT",
  "request_id": "req_20261202_001",
  "final": true
}
```

超额时返回 `409`：

```json
{
  "success": false,
  "code": "RESERVATION_INSUFFICIENT",
  "message": "实际用量超过预扣积分",
  "data": { "required_additional_credits": 1 }
}
```

### 4.4 支付回调签名

```text
canonical = timestamp + "." + SHA256_HEX(rawBody)
signature = HMAC-SHA256(canonical, LSA_PAYMENT_SANDBOX_SECRET)
Header: X-Payment-Timestamp, X-Payment-Signature
```

## 5. 限流与超时

- 产品 API 当前未内置限流，接入方需自行控制重试与并发；建议在网关层按 Key ID 限流。
- 建议客户端连接超时 3s、读超时 10s；重试仅针对幂等请求。
