# LSA 产品接入说明

面向接入方研发：如何开通产品、调用 LSA API、上报用量、处理 Webhook。

## 1. 接入流程

1. 平台运营在后台创建产品，并签发产品凭证（Key ID + Secret）。
2. 接入方保存 Secret（仅签发/轮换时返回一次），服务端安全存储。
3. 接入方为终端租户调用「租户开通」接口，建立外部租户与 LSA 租户的映射。
4. 按业务选择：订阅套餐 / 积分充值 / 积分预扣 + 用量上报 + 结算。
5. 配置 Webhook 端点，接收订单、钱包、订阅等事件。
6. 上线前按第 6 节清单联调。

## 2. 认证：HMAC-SHA256

每个请求必须携带：

| Header | 说明 |
| --- | --- |
| `Authorization` | 固定 `LSA-HMAC` |
| `X-LSA-Key-Id` | 产品凭证 Key ID |
| `X-LSA-Timestamp` | Unix 秒级时间戳，与服务器偏差 ≤ 300 秒 |
| `X-LSA-Nonce` | 8–128 位随机串，10 分钟内不可重复 |
| `X-LSA-Signature` | 小写十六进制 HMAC-SHA256 |

签名原文（字段间用 `\n` 连接）：

```text
HTTP_METHOD
REQUEST_PATH
CANONICAL_QUERY_STRING
TIMESTAMP
NONCE
SHA256_HEX(RAW_BODY)
```

Query String 规范化：按 key、value 升序排序后重新 `rawurlencode`，无参数时为空字符串。
签名值：`hash_hmac('sha256', canonical, secret)`。

> 可运行示例见 [lsa-client.php](./examples/lsa-client.php)。

## 3. 通用响应

```json
{
  "success": true,
  "code": "OK",
  "message": "success",
  "data": {},
  "request_id": "01HZX..."
}
```

失败时 HTTP 状态码 + `code` 表达错误，例如 `INSUFFICIENT_CREDITS`、`TENANT_PRODUCT_MISMATCH`、`RESERVATION_INSUFFICIENT`。
排障时请保存响应中的 `request_id`。

## 4. 主要接口

| 方法 | 路径 | 说明 |
| --- | --- | --- |
| POST | `/api/v1/tenants` | 开通/获取租户（幂等） |
| GET | `/api/v1/tenants/{tenant}` | 查询租户 |
| POST | `/api/v1/identity/user-mappings` | 外部用户映射 |
| GET | `/api/v1/tenants/{tenant}/wallet` | 查询钱包余额 |
| GET | `/api/v1/tenants/{tenant}/plans` | 可选套餐 |
| POST | `/api/v1/subscriptions` | 订阅套餐 |
| POST | `/api/v1/credits/reservations` | 创建积分预扣 |
| POST | `/api/v1/credits/reservations/{id}/top-up` | 预扣补扣 |
| POST | `/api/v1/credits/reservations/{id}/settle` | 结算 |
| POST | `/api/v1/usage/events` | 用量事件上报 |
| POST | `/api/v1/orders` | 创建订单（充值/订阅） |
| POST | `/api/v1/orders/{id}/payment` | 发起支付 |
| GET | `/api/v1/orders/{id}/recharge-result` | 查询充值结果 |
| POST | `/api/v1/payments/callbacks/{provider}` | 支付渠道回调（公开，签名校验） |

完整字段与错误码见《第三份：LSA_API接口规范_V1.1.md》。

### 4.1 预扣 + 用量 + 结算（推荐模型）

```text
POST /credits/reservations   {request_id, estimated_credits, feature_code}
POST /usage/events           {request_id, event_seq, reservation_id, usage:{input_tokens, output_tokens}}
POST /credits/reservations/{id}/settle  {request_id, final:true}
```

- `request_id` 是业务幂等键：重复预扣返回同一预扣单，重复结算返回同一结算单。
- 同一预扣下 `event_seq` 唯一，重复上报不重复计费。
- 实际用量超过预扣时，结算返回 `409 RESERVATION_INSUFFICIENT`，按 `data.required_additional_credits` 调用补扣接口后再次结算。

## 5. Webhook

### 5.1 事件

`subscription.created`、`subscription.updated`、`subscription.expired`、`subscription.canceled`、`entitlement.updated`、`wallet.credited`、`wallet.adjusted`、`credit.reservation.expired`、`credit.settled`、`order.paid`、`order.refunded`。

### 5.2 请求头与签名

```text
X-LSA-Event-Id:   事件 ULID（接收方按此幂等）
X-LSA-Timestamp:  Unix 秒
X-LSA-Signature:  HMAC-SHA256(secret, timestamp + "." + SHA256_HEX(rawBody))
```

事件体：

```json
{
  "event_id": "01HZX...",
  "event_type": "order.paid",
  "created_at": "2026-12-02T10:00:00+00:00",
  "product_id": "01HZX...",
  "tenant_id": "01HZX...",
  "data": {}
}
```

### 5.3 接收要求

- 验签通过后再处理业务；用 `event_id` 去重。
- 2xx 视为成功；其余状态按指数退避重试（60s × 2^(n-1)，上限 3600s，默认最多 5 次）。
- 处理逻辑应快速返回，重活走本地队列。
- Webhook 失败不影响 LSA 已完成账务；可在后台「Webhook 投递日志」人工重试。

## 6. 联调清单

- [ ] 时间同步（NTP），避免 ±300s 窗口失败
- [ ] Nonce 使用随机值且不重复
- [ ] 所有写接口带业务幂等键
- [ ] 覆盖：积分不足、超额补扣、重复回调、重复结算
- [ ] Webhook 验签、`event_id` 去重、失败重试
- [ ] 跨产品访问返回 `403 TENANT_PRODUCT_MISMATCH`
- [ ] 上线前执行 `php artisan lsa:consistency:check`
