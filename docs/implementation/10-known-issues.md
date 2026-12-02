# LSA 已知问题与后续建议

## 1. 功能与架构

| 编号 | 问题 | 影响 | 建议 |
| --- | --- | --- | --- |
| K-01 | 产品 API 未内置限流 | 恶意/异常调用可能压垮服务 | 网关或 Laravel RateLimiter 按 Key ID / IP 限流 |
| K-02 | Webhook 目标地址未做 SSRF 校验 | 可配置内网地址 | 仅允许 HTTPS，禁止内网/回环地址 |
| K-03 | 沙箱支付密钥有默认值 | 生产误用默认密钥 | 非 local/testing 环境强制校验非默认值 |
| K-04 | 后台时间按 UTC 展示 | 比北京时间少 8 小时 | 后续前端按浏览器时区转换 |
| K-05 | Outbox 为轮询模式（每分钟） | 事件有最多约 1 分钟延迟 | 量大时可改为队列驱动或缩短周期 |
| K-06 | 单实例 Redis 承担 cache/session/queue/nonce | Redis 故障影响认证与队列 | 生产使用主从/哨兵并配置持久化 |

## 2. 已有模块前端

- 阶段 9 仅交付「平台运营」相关页面（Webhook、投递、Outbox、审计、统计、待补扣）。
- 产品、租户、订阅、积分、定价、订单、退款等历史模块暂未提供后台 Vue 页面，接口已可用；后续单独排期。
- 非超管账号需要在「权限管理 → 角色」中分配菜单与按钮权限后才会显示。

## 3. 工程与构建

| 编号 | 问题 | 说明 |
| --- | --- | --- |
| K-07 | `npm run build` 的 vue-tsc 失败 | 仓库既有 `defineModel` 默认值类型错误：`areaTree.vue`、`area/index.vue`、`UploadFiles.vue`；`vite build` 可正常产出 |
| K-08 | 前端依赖漏洞 | `yarn audit`：1 Critical / 13 High / 9 Moderate / 4 Low，主要来自 tinymce、vue-i18n、fast-xml-parser（cos-js-sdk-v5）、postcss |
| K-09 | PHPUnit 弃用提示 | PHP 8.5 下 `PDO::MYSQL_ATTR_SSL_CA` 弃用，测试标记 DEPR，不影响结果 |
| K-10 | 无 Git 仓库 | 当前目录未初始化 Git，缺少版本回滚手段 | 上线前纳入版本管理 |

## 4. 运维

- 必须配置 `schedule:run`（每分钟）与队列 Worker，否则 Webhook 不会投递。
- 建议每日执行 `php artisan lsa:consistency:check` 并接入监控告警。
- 数据库与 `.env` 定期备份；LSA 账本表只追加，禁止手工改历史流水。
- 支付回调与产品 API 依赖 Redis，Redis 不可用时返回 `SERVICE_UNAVAILABLE`。

## 5. 后续可选增强

- 产品 API OpenAPI/Swagger 自动生成。
- Outbox 死信队列与告警。
- Webhook 端点健康检查与自动停用。
- 运营统计增加趋势图与导出。
- 多语言（中/英）与浏览器时区展示。
