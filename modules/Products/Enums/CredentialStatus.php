<?php

declare(strict_types=1);

namespace Modules\Products\Enums;

/**
 * 产品凭证状态。
 *
 * 与数据库设计相比新增 DISABLED，用于区分“临时禁用”和“永久撤销”。
 */
enum CredentialStatus: string
{
    case ACTIVE = 'ACTIVE';

    case ROTATING = 'ROTATING';

    case DISABLED = 'DISABLED';

    case REVOKED = 'REVOKED';

    case EXPIRED = 'EXPIRED';

    /**
     * 是否可用于验签（轮换过渡期内新旧凭证都可用）。
     */
    public function isUsable(): bool
    {
        return $this === self::ACTIVE || $this === self::ROTATING;
    }
}
