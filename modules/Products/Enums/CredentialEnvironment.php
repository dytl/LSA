<?php

declare(strict_types=1);

namespace Modules\Products\Enums;

/**
 * 产品凭证环境，同库按 environment 隔离测试与正式流量。
 */
enum CredentialEnvironment: string
{
    case TEST = 'test';

    case LIVE = 'live';
}
