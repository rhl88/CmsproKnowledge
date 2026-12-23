<?php

namespace App\Apps\CmsproKnowledge;

use App\Apps\CmsproKnowledge\Services\ContentSyncService;
use App\Apps\CmsproKnowledge\Services\MarkdownSyncService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;

/**
 * AI 知识库（cmspro.knowledge）· 服务提供者
 *
 * 职责：
 * 1. register：合并默认配置（Config/retrieval.php → config('apps.cmspro.knowledge')）、加载辅助函数
 * 2. boot：注册后台页面路由、后台 JSON 接口路由、视图命名空间
 *
 * 路由前缀与中间件：
 * | 端       | 前缀                              | 中间件                                         |
 * | -------- | --------------------------------- | ---------------------------------------------- |
 * | 后台页面 | /admin/cmspro/knowledge           | web + auth:admin                               |
 * | 后台接口 | /api/admin/cmspro/knowledge       | web + auth:admin + ForceJsonResponse           |
 */
class ServiceProvider extends BaseServiceProvider
{
    public const APP_PATH = 'app/Apps/CmsproKnowledge';

    public const APP_ID = 'cmspro.knowledge';

    public const CONFIG_KEY = 'apps.cmspro.knowledge';

    public const VIEW_NAMESPACE = 'cmspro.knowledge';

    public const CONFIG_CODE_PREFIX = 'app_cmspro_knowledge_';

    public function register(): void
    {
        $this->mergeConfigFrom(
            base_path(self::APP_PATH . '/Config/retrieval.php'),
            self::CONFIG_KEY
        );

        require_once base_path(self::APP_PATH . '/helpers.php');

        // 注册 Artisan 命令（供任务管理应用调度或手动执行）
        $this->commands([
            \App\Apps\CmsproKnowledge\Console\Commands\MddocSyncCommand::class,
            \App\Apps\CmsproKnowledge\Console\Commands\ContentSyncCommand::class,
        ]);
    }

    public function boot(): void
    {
        $this->registerRoutes();
        $this->loadViews();
        $this->registerSchedule();
    }

    /**
     * 注册 Markdown 文档连接器定时同步（每分钟检查一次，按连接器配置频率与断点决定是否执行）
     */
    protected function registerSchedule(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->call(function () {
                app(MarkdownSyncService::class)->runScheduled();
            })->everyMinute()
                ->name('cmspro.knowledge.mddoc-sync')
                ->withoutOverlapping(10);

            $schedule->call(function () {
                app(ContentSyncService::class)->runScheduled();
            })->everyMinute()
                ->name('cmspro.knowledge.content-sync')
                ->withoutOverlapping(10);
        });
    }

    protected function registerRoutes(): void
    {
        // 后台管理页面
        Route::prefix('admin/cmspro/knowledge')
            ->namespace('App\Apps\CmsproKnowledge\Controllers\Admin')
            ->middleware(['web', 'auth:admin'])
            ->name('cmspro.knowledge.admin.')
            ->group(base_path(self::APP_PATH . '/Routes/admin.php'));

        // 后台 JSON 接口（ForceJsonResponse：校验失败统一返回 422 JSON，避免 302 重定向）
        Route::prefix('api/admin/cmspro/knowledge')
            ->namespace('App\Apps\CmsproKnowledge\Controllers\Admin')
            ->middleware([
                'web',
                'auth:admin',
                \App\Apps\CmsproKnowledge\Http\Middleware\ForceJsonResponse::class,
            ])
            ->name('cmspro.knowledge.admin.api.')
            ->group(base_path(self::APP_PATH . '/Routes/admin_api.php'));
    }

    protected function loadViews(): void
    {
        $this->loadViewsFrom(
            base_path(self::APP_PATH . '/Views'),
            self::VIEW_NAMESPACE
        );
    }
}