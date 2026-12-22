<?php

/**
 * AI 知识库 · 后台管理页面路由
 *
 * 前缀：/admin/cmspro/knowledge
 * 中间件：web + auth:admin（由 ServiceProvider 统一挂载）
 */

use App\Apps\CmsproKnowledge\Controllers\Admin\KnowledgeBaseController;
use App\Apps\CmsproKnowledge\Controllers\Admin\KnowledgeDocumentController;
use App\Apps\CmsproKnowledge\Controllers\Admin\SearchController;
use App\Apps\CmsproKnowledge\Controllers\Admin\SettingController;
use Illuminate\Support\Facades\Route;

// 知识库列表（含新增 / 编辑页）
Route::get('/', [KnowledgeBaseController::class, 'index'])->name('bases.index');
Route::get('/create', [KnowledgeBaseController::class, 'create'])->name('bases.create');
Route::get('/{id}/edit', [KnowledgeBaseController::class, 'edit'])->whereNumber('id')->name('bases.edit');

// 文档管理（固定路径放在知识库动态路由之后，段数不同不冲突）
Route::get('/documents', [KnowledgeDocumentController::class, 'index'])->name('documents.index');
Route::get('/documents/create', [KnowledgeDocumentController::class, 'create'])->name('documents.create');
Route::get('/documents/upload', [KnowledgeDocumentController::class, 'uploadPage'])->name('documents.upload');
Route::get('/documents/{id}/edit', [KnowledgeDocumentController::class, 'edit'])->whereNumber('id')->name('documents.edit');

// 检索测试
Route::get('/search', [SearchController::class, 'index'])->name('search.index');

// 应用设置
Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');