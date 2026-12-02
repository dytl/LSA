<?php

declare(strict_types=1);

namespace Modules\Tenants\Enums;

/**
 * LSA 租户成员角色。
 */
enum TenantMemberRole: string
{
    case OWNER = 'owner';

    case ADMIN = 'admin';

    case MEMBER = 'member';
}
