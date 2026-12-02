# LSA 安全审计报告

审计时间：2026-12-02
范围：LSA 业务模块（Products / Tenants / Billing / Credits / Metering / Commerce / Platform）及依赖。
方式：代码走查 + 自动化测试 + `composer audit` + `yarn audit`。

## 1. 结论摘要

- 未发现可直接利用的高危业务漏洞（认证绕过、越权读写、SQL 注入、明文密钥）。
- 关键安全机制均已实现：HMAC 签名、时间戳窗口、Nonce 防重放、密钥加密存储、租户/产品隔离、幂等、审计。
- 需在上线前处理或接受的风险：产品 API 无限流、沙箱支付默认密钥、前端依赖存在已知漏洞、Nginx 层需强制 HTTPS。
- PHP 依赖：升级 Symfony 组件后 `composer audit` 已为 **0 漏洞**。
- 前端依赖：`yarn audit` 报告 27 项（1 Critical / 13 High / 9 Moderate / 4 Low），均来自既有 CatchAdmin 前端依赖。

## 2. 已落实的安全控制

| 控制项 | 实现 | 结论 |
| --- | --- | --- |
| 产品 API 认证 | `AuthenticateProduct`：HMAC-SHA256 + `hash_equals` | 通过 |
| 时间戳窗口 | ±300 秒，防过期请求 | 通过 |
| 防重放 | Redis `SET NX EX 600`，key = key_id + sha256(nonce) | 通过 |
| 凭证密钥存储 | `Crypt::encryptString`，仅签发/轮换返回一次明文；记录 fingerprint | 通过 |
| 产品凭证状态 | 吊销、过期、未生效、产品停用均拒绝 | 通过 |
| 租户/产品隔离 | 请求绑定 `lsa_product`，跨产品访问返回 `TENANT_PRODUCT_MISMATCH` | 通过（有测试） |
| 权限控制 | 后台路由走 CatchAdmin 认证 + PermissionGate；超管除外需显式授权 | 通过 |
| 敏感操作审计 | Webhook 增删改/轮换、退款、预扣释放、定价变更写 `audit_logs` | 通过 |
| 金额与积分一致性 | 事务 + 行锁 + 不可变流水；`lsa:consistency:check` | 通过 |
| 支付回调 | HMAC-SHA256 + 300 秒窗口 + 金额/币种/状态校验 + 幂等 | 通过 |
| Webhook 签名 | `HMAC-SHA256(secret, timestamp.sha256(body))`，密钥加密存储 | 通过 |
| 敏感信息日志 | 安全日志只记录 key_id/ip/path，不记录 secret、签名原文、请求体 | 通过 |
| SQL 注入 | 全部使用 Eloquent/Query Builder；`whereRaw` 仅静态表达式 | 通过 |
| 批量赋值 | 模型 `fillable` 白名单 | 通过 |
| 调试信息 | 生产要求 `APP_DEBUG=false`；产品 API 统一错误体不暴露堆栈 | 配置项 |

## 3. 风险与建议

### 3.1 产品 API 未内置限流（中）

当前 HMAC 认证后无按 Key ID 的限流。建议在网关（Nginx/Kong）或 Laravel `RateLimiter` 增加：
- 每 Key ID 每分钟请求数；
- 单租户并发预扣上限；
- 失败认证的 IP 级封禁。

### 3.2 沙箱支付默认密钥（中）

`config/lsa.php` 中 `LSA_PAYMENT_SANDBOX_SECRET` 存在默认值 `lsa-sandbox-secret`。
生产必须显式配置强随机值，并建议启动时校验：非 local/testing 环境禁止使用默认值。

### 3.3 前端依赖漏洞（高，既有依赖）

`yarn audit` 主要贡献包：

| 包 | 最高等级 | 建议 |
| --- | --- | --- |
| tinymce | High | 升级到修复版本；若不使用可移除 |
| fast-xml-parser（cos-js-sdk-v5 传递依赖） | Critical | 升级 cos-js-sdk-v5 或锁定 fast-xml-parser ≥ 5.12.1 |
| @intlify/shared / vue-i18n / @intlify/core-base | High | 升级 vue-i18n 至修复版本 |
| postcss | Moderate/High | 升级构建链 |
| vue-template-compiler / echarts | Moderate | 随框架升级 |

这些包不参与 LSA 产品 API 的请求处理，但会进入后台前端产物，建议在下一次前端依赖升级中统一处理。

### 3.4 HTTPS 与安全响应头（部署要求）

- Nginx 强制 HTTPS，HSTS、`X-Content-Type-Options`、`X-Frame-Options`、`Content-Security-Policy`。
- 后台建议限制来源 IP 或启用 VPN。
- `.env` 权限 600，禁止提交仓库。

### 3.5 后台账号安全

- 依赖 CatchAdmin 密码策略；建议启用强密码、定期更换、离岗禁用。
- 超级管理员仅保留必要数量，日常运营使用分配了最小权限的角色。
- 定期抽查「审计日志」中的退款、密钥轮换、定价变更。

## 4. 依赖审计命令

```bash
composer audit
cd web && yarn audit --groups dependencies
```

## 5. 遗留说明

- 本次未做渗透测试、压力测试与真实支付渠道安全评估。
- Webhook 出站请求未限制目标域名/内网地址（SSRF 面）。建议对 `endpoint_url` 增加 HTTPS 与内网地址黑名单校验。
