<?php

namespace App\Apps\CmsproKnowledge\Controllers\Admin\Concerns;

use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 后台接口公共能力
 *
 * 统一响应格式（ApiResponse）、管理员权限判断、分页参数读取。
 */
trait AdminApi
{
    /**
     * 成功响应
     */
    protected function ok(mixed $data = null, string $message = '操作成功'): JsonResponse
    {
        return response()->json(ApiResponse::success($data, $message));
    }

    /**
     * 失败响应（业务错误）
     */
    protected function fail(string $message, int $code = 40001, int $status = 200): JsonResponse
    {
        return response()->json(ApiResponse::error($code, $message), $status);
    }

    /**
     * 无权限响应
     */
    protected function deny(): JsonResponse
    {
        return response()->json(ApiResponse::error(40301, '无操作权限'), 403);
    }

    /**
     * 当前管理员是否具备权限码（super_admin 由 hasPermission 内部放行）
     *
     * cmspro.knowledge.manage 为应用总控权限，拥有该权限等同拥有全部模块权限。
     */
    protected function adminCan(string $code): bool
    {
        $user = auth('admin')->user();
        if ($user === null) {
            return false;
        }

        if ($user->hasPermission($code)) {
            return true;
        }

        return $code !== 'cmspro.knowledge.manage' && $user->hasPermission('cmspro.knowledge.manage');
    }

    /**
     * 后台页面入口权限校验（无权限返回 403 页面）
     */
    protected function guardPage(string $code): void
    {
        if (! $this->adminCan($code)) {
            abort(403, '无操作权限');
        }
    }

    /**
     * 读取分页条数（统一读取前端 per_page，与 Layui request.limitName 对齐）
     */
    protected function perPage(Request $request, int $default = 15, int $max = 100): int
    {
        return max(1, min($max, (int) $request->input('per_page', $default)));
    }
}