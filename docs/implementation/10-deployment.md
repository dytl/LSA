# LSA 部署文档

适用范围：CatchAdmin V5 + LSA（License & Subscription Administration）模块化单体应用。
部署形态：Nginx + PHP-FPM + MySQL 8 + Redis 5+ + 队列 Worker + Laravel 调度器。

## 1. 环境要求

| 组件 | 版本要求 | 说明 |
| --- | --- | --- |
| PHP | 8.3+（已验证 8.5） | 需扩展：pdo_mysql、mbstring、openssl、redis、bcmath |
| MySQL | 8.0+ | 推荐 8.0/8.4，`utf8mb4` |
| Redis | 5.0+ | 用于 cache、session、queue、HMAC nonce |
| Node.js | 20+ | 仅构建后台前端时需要 |
| Composer | 2.x | 安装 PHP 依赖 |

## 2. 首次部署

```bash
# 1. 拉取代码并安装依赖
composer install --no-dev --optimize-autoloader

# 2. 环境文件
cp .env.example .env
php artisan key:generate
```

`.env` 关键配置：

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://lsa.example.com
APP_TIMEZONE=UTC

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=lsa
DB_USERNAME=lsa
DB_PASSWORD=******

REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=******
QUEUE_CONNECTION=redis
CACHE_STORE=redis
SESSION_DRIVER=redis

# 支付沙箱回调密钥（生产必须显式设置，禁止使用默认值）
LSA_PAYMENT_SANDBOX_SECRET=******

# Webhook 投递参数（可选）
LSA_WEBHOOK_MAX_ATTEMPTS=5
LSA_WEBHOOK_TIMEOUT_SECONDS=10
```

> LSA 数据表中的时间统一存 UTC；后台展示沿用现有前端策略，未做浏览器时区转换。

```bash
# 3. 数据库初始化
php artisan migrate --force
php artisan catch:install            # 首次安装 CatchAdmin（已有库可跳过）
php artisan catch:module:install --all

# LSA 各模块迁移（按实际模块）
php artisan catch:migrate Products
php artisan catch:migrate Tenants
php artisan catch:migrate Billing
php artisan catch:migrate Credits
php artisan catch:migrate Metering
php artisan catch:migrate Commerce
php artisan catch:migrate Platform

# 4. 平台运营菜单（幂等）
php artisan catch:db:seed Platform

# 5. 构建后台前端
cd web
npm install
npm run build           # 产物输出到 public/admin
```

## 3. 常驻进程

```bash
# 队列 Worker（生产建议 Supervisor 管理）
php artisan queue:work --queue=default --tries=3 --timeout=120

# 调度器（每分钟触发 Outbox 投递、每日积分过期）
php artisan schedule:work
# 或 crontab：* * * * * cd /var/www/lsa && php artisan schedule:run >> /dev/null 2>&1
```

已注册的定时任务：

| 任务 | 频率 | 说明 |
| --- | --- | --- |
| `lsa:outbox:dispatch` | 每分钟 | Webhook 异步投递与指数退避重试 |
| 积分批次过期 | 每日 02:00 | 仅过期未冻结余额 |
| `auth:clear-resets` | 每日 03:10 | Laravel 默认任务 |

## 4. Nginx 参考配置

```nginx
server {
    listen 443 ssl http2;
    server_name lsa.example.com;
    root /var/www/lsa/public;

    index index.php;
    charset utf-8;
    client_max_body_size 20m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

## 5. 运维命令

```bash
# 账务一致性检查（只读；发现不一致返回非 0）
php artisan lsa:consistency:check

# 手动触发一次 Outbox 投递
php artisan lsa:outbox:dispatch --limit=100

# 查看后台路由与产品 API 路由
php artisan route:list --path=webhook
php artisan route:list --path=api/v1
```

建议将 `lsa:consistency:check` 纳入每日巡检或监控告警。

## 6. 发布与回滚

1. 发布前备份数据库与 `.env`。
2. `php artisan down`（可选）→ 拉代码 → `composer install` → 迁移 → 清理缓存：

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart
php artisan up
```

3. 前端重新 `npm run build`。
4. 回滚：代码回退 + 数据库按发布前备份恢复；LSA 账本表只追加，禁止直接改历史流水。

## 7. 故障排查

| 现象 | 排查方向 |
| --- | --- |
| 产品 API 全部 401 | 检查 `X-LSA-*` 头、时钟偏差（±300s）、Redis nonce 是否可用 |
| 支付回调 401 | 检查 `LSA_PAYMENT_SANDBOX_SECRET`、时间戳与签名原文 |
| Webhook 一直 PENDING | 检查 `schedule:run` / `schedule:work` 与队列日志 |
| 余额与后台不一致 | 执行 `php artisan lsa:consistency:check`，核对流水与批次 |
| 后台菜单缺失 | 确认已执行 Platform 菜单 Seeder，并为非超管角色分配权限 |
