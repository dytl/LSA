# LSA 测试报告

测试时间：2026-12-02
环境：Windows 10 + PHP 8.5.12 + Laravel 13 + MySQL 8（`lsa_testing`）+ Redis 5（本地）
命令：`php artisan test`
结果：**84 个测试全部通过，482 条断言，0 失败**。

> 说明：PHP 8.5 对 `PDO::MYSQL_ATTR_SSL_CA` 的弃用提示会使 83 个测试被 PHPUnit 标记为 `DEPR`（黄色感叹号），
> 但断言全部通过、退出码为 0，与业务逻辑无关。

## 1. 测试分层

| 分层 | 文件 | 用例数 | 覆盖 |
| --- | --- | --- | --- |
| 单元 | `tests/Unit/ApiResponseTest.php` | 3 | 统一响应结构、错误码 |
| 基础设施 | `InfrastructureTest.php` | 5 | 时区、Redis、队列、数据库连接 |
| 产品认证 | `ProductHmacAuthTest.php` | 7 | 签名、时间戳、nonce、凭证状态 |
| 产品凭证 | `ProductCredentialServiceTest.php` | 3 | 签发、轮换、加密存储 |
| 租户身份 | `TenantIdentityApiTest.php` | 5 | 开通租户、用户映射、跨产品隔离 |
| 订阅权益 | `SubscriptionEntitlementTest.php` | 6 | 订阅、续费、取消、过期、权益 |
| 积分钱包 | `CreditWalletTest.php` | 8 | 发放、FEFO 消费、过期、并发保护 |
| 预扣 | `ReservationTest.php` | 8 | 冻结、幂等、释放、超时扫描 |
| 用量结算 | `UsageSettlementTest.php` | 12 | 用量、超额、补扣、结算、幂等 |
| 订单支付 | `OrderPaymentTest.php` | 11 | 下单、支付、回调、退款、重复回调 |
| Webhook/Outbox | `WebhookOutboxTest.php` | 9 | 事件生成、签名投递、退避、重试、审计、统计 |
| 全流程联调 | `EndToEndIntegrationTest.php` | 3 | 端到端主流程、超额/不足、一致性检查 |
| 其他 | `ApiV1PingTest` / `QueueTest` / `ExampleTest` | 3 | 健康检查、队列、示例 |

## 2. 验收场景覆盖

| 任务书验收点 | 覆盖测试 |
| --- | --- |
| 产品接入、租户创建、用户映射 | `TenantIdentityApiTest`、`EndToEndIntegrationTest` |
| HMAC 签名、防重放、凭证 | `ProductHmacAuthTest`、`ProductCredentialServiceTest` |
| 订阅创建/续费/取消/到期 | `SubscriptionEntitlementTest` |
| 积分发放、FEFO、过期、并发 | `CreditWalletTest` |
| 预扣、释放、超时标记 | `ReservationTest` |
| 多次用量、超额、补扣、结算、重复请求 | `UsageSettlementTest`、`EndToEndIntegrationTest` |
| 下单、支付回调、充值结果、退款 | `OrderPaymentTest`、`EndToEndIntegrationTest` |
| Outbox 与业务同事务、失败不影响账务 | `WebhookOutboxTest`、`EndToEndIntegrationTest` |
| Webhook 签名、退避、人工重试、幂等 | `WebhookOutboxTest`、`EndToEndIntegrationTest` |
| 审计日志、运营统计、待补扣 | `WebhookOutboxTest`、后台接口 |
| 跨产品隔离 | `TenantIdentityApiTest`、`EndToEndIntegrationTest` |
| 账务一致性 | `EndToEndIntegrationTest` + `lsa:consistency:check` |

## 3. 全流程联调测试内容

`EndToEndIntegrationTest::test_full_flow_from_onboarding_to_settlement_and_webhook_retry`：

1. 开通租户 → 2. 用户映射 → 3. 充值下单（幂等）→ 4. 发起支付 + 回调（重复回调）→
5. 预扣（重复请求）→ 6. 多次用量上报（重复 event_seq）→ 7. 结算（重复结算）→
8. 校验 Outbox 事件 → 9. Webhook 失败、人工重试、签名与幂等 → 10. 跨产品隔离 →
11. 钱包/批次/流水一致性 + `lsa:consistency:check`。

`test_overage_topup_and_insufficient_credits_are_handled` 覆盖积分不足与超额补扣。

`test_consistency_command_detects_corrupted_wallet` 验证一致性命令能发现人为篡改的余额。

## 4. 未覆盖/未验证

- 真实外网 Webhook 接收与网络异常（测试使用 `Http::fake`）。
- 真实支付渠道回调（仅沙箱签名）。
- 生产级并发压测、长时间稳定性与故障注入。
- 浏览器端到端 UI 自动化（页面通过 `vite build` 验证可编译）。
- `npm run build` 的 `vue-tsc` 阶段被仓库既有类型错误阻断（`areaTree.vue`、`area/index.vue`、`UploadFiles.vue`），与本次改动无关。
