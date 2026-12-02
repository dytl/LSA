<?php

declare(strict_types=1);

namespace Modules\Tenants\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Modules\Tenants\Models\LsaUser;

/**
 * LSA 用户管理（只读）。
 *
 * 用户由产品 API 身份映射创建，后台不提供登录密码维护。
 */
class LsaUserController extends CatchController
{
    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return LsaUser::query()
            ->when($request->filled('username'), fn ($query) => $query->where('username', 'like', '%' . $request->input('username') . '%'))
            ->when($request->filled('display_name'), fn ($query) => $query->where('display_name', 'like', '%' . $request->input('display_name') . '%'))
            ->when($request->filled('email'), fn ($query) => $query->where('email', 'like', '%' . $request->input('email') . '%'))
            ->when($request->filled('status'), fn ($query) => $query->where('status', (int) $request->input('status')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function show(LsaUser $user): LsaUser
    {
        return $user->load('memberships', 'productMappings');
    }
}
