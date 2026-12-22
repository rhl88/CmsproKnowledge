<?php

namespace App\Apps\CmsproKnowledge\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * 后台接口 · 强制 JSON 响应中间件
 *
 * 未携带 Accept: application/json 的 POST/PUT 校验失败会被框架重定向为 302 HTML；
 * 改写 Accept 头后统一返回 422 JSON，仅挂载到 admin_api 路由组。
 */
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next)
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}