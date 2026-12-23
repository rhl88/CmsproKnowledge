<?php

/**
 * AI 知识库 · 后台 JSON 接口路由
 *
 * 前缀：/api/admin/cmspro/knowledge
 * 中间件：web + auth:admin + ForceJsonResponse（由 ServiceProvider 统一挂载）
 * 统一响应：ApiResponse::success / ApiResponse::error / ApiResponse::paginate
 */

use App\Apps\CmsproKnowledge\Controllers\Admin\ConnectorController;
use App\Apps\CmsproKnowledge\Controllers\Admin\KnowledgeBaseController;
use App\Apps\CmsproKnowledge\Controllers\Admin\KnowledgeDocumentController;
use App\Apps\CmsproKnowledge\Controllers\Admin\SearchController;
use App\Apps\CmsproKnowledge\Controllers\Admin\SettingController;
use Illuminate\Support\Facades\Route;

// ── 知识库 ────────────────────────────────────────────────────
Route::get('/bases', [KnowledgeBaseController::class, 'list'])->name('bases.list');
Route::get('/bases/options', [KnowledgeBaseController::class, 'options'])->name('bases.options');
Route::post('/bases', [KnowledgeBaseController::class, 'store'])->name('bases.store');
Route::get('/bases/{id}', [KnowledgeBaseController::class, 'show'])->whereNumber('id')->name('bases.show');
Route::put('/bases/{id}', [KnowledgeBaseController::class, 'update'])->whereNumber('id')->name('bases.update');
Route::post('/bases/{id}/toggle', [KnowledgeBaseController::class, 'toggle'])->whereNumber('id')->name('bases.toggle');
Route::delete('/bases/{id}', [KnowledgeBaseController::class, 'destroy'])->whereNumber('id')->name('bases.destroy');

// ── 文档 ──────────────────────────────────────────────────────
Route::get('/documents', [KnowledgeDocumentController::class, 'list'])->name('documents.list');
Route::post('/documents', [KnowledgeDocumentController::class, 'store'])->name('documents.store');
Route::post('/documents/upload', [KnowledgeDocumentController::class, 'upload'])->name('documents.upload');
Route::post('/documents/batch-reindex', [KnowledgeDocumentController::class, 'batchReindex'])->name('documents.batch-reindex');
Route::get('/documents/{id}', [KnowledgeDocumentController::class, 'show'])->whereNumber('id')->name('documents.show');
Route::put('/documents/{id}', [KnowledgeDocumentController::class, 'update'])->whereNumber('id')->name('documents.update');
Route::post('/documents/{id}/reindex', [KnowledgeDocumentController::class, 'reindex'])->whereNumber('id')->name('documents.reindex');
Route::delete('/documents/{id}', [KnowledgeDocumentController::class, 'destroy'])->whereNumber('id')->name('documents.destroy');

// ── 检索测试 / 对话测试 ────────────────────────────────────────
Route::post('/search', [SearchController::class, 'query'])->name('search.query');
Route::post('/chat', [SearchController::class, 'chat'])->name('chat.test');

// ── 应用设置 ──────────────────────────────────────────────────
Route::get('/settings', [SettingController::class, 'show'])->name('settings.show');
Route::post('/settings/save', [SettingController::class, 'save'])->name('settings.save');

// ── 拓展功能（Markdown 文档连接器 / 站点内容连接器）────────────
Route::get('/connectors/sync-settings', [ConnectorController::class, 'syncSettings'])->name('connectors.sync-settings');
Route::post('/connectors/sync-settings', [ConnectorController::class, 'saveSyncSettings'])->name('connectors.sync-settings.save');
Route::get('/connectors/mddoc', [ConnectorController::class, 'panel'])->name('connectors.mddoc.panel');
Route::post('/connectors/mddoc/config', [ConnectorController::class, 'saveConfig'])->name('connectors.mddoc.config');
Route::post('/connectors/mddoc/sync', [ConnectorController::class, 'sync'])->name('connectors.mddoc.sync');
Route::get('/connectors/mddoc/sync-settings', [ConnectorController::class, 'syncSettings'])->name('connectors.mddoc.sync-settings');
Route::post('/connectors/mddoc/sync-settings', [ConnectorController::class, 'saveSyncSettings'])->name('connectors.mddoc.sync-settings.save');
Route::get('/connectors/mddoc/task', [ConnectorController::class, 'markdownTaskStatus'])->name('connectors.mddoc.task');
Route::post('/connectors/mddoc/task/register', [ConnectorController::class, 'markdownRegisterTask'])->name('connectors.mddoc.task.register');
Route::get('/connectors/content', [ConnectorController::class, 'contentPanel'])->name('connectors.content.panel');
Route::post('/connectors/content/config', [ConnectorController::class, 'contentSaveConfig'])->name('connectors.content.config');
Route::post('/connectors/content/sync', [ConnectorController::class, 'contentSync'])->name('connectors.content.sync');
Route::get('/connectors/content/sync-settings', [ConnectorController::class, 'syncSettings'])->name('connectors.content.sync-settings');
Route::post('/connectors/content/sync-settings', [ConnectorController::class, 'saveSyncSettings'])->name('connectors.content.sync-settings.save');
Route::get('/connectors/content/task', [ConnectorController::class, 'contentTaskStatus'])->name('connectors.content.task');
Route::post('/connectors/content/task/register', [ConnectorController::class, 'contentRegisterTask'])->name('connectors.content.task.register');