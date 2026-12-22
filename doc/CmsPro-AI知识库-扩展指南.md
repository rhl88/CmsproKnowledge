# CmsPro AI 知识库 · 扩展指南

| 项目 | 内容 |
| --- | --- |
| 应用名称 | AI知识库 |
| 应用版本 | 1.0.0 |
| 应用 ID | `cmspro.knowledge` |
| 文档更新日期 | 2026-12-22 |

## 一、架构概览

```
app/Apps/CmsproKnowledge
├── Config/retrieval.php            # 默认配置（向量模型、重排、切片、召回）
├── Controllers/Admin/              # 后台页面与 JSON 接口控制器
│   ├── Concerns/AdminApi.php       # 统一响应、权限、分页工具
│   ├── KnowledgeBaseController.php
│   ├── KnowledgeDocumentController.php
│   ├── SearchController.php
│   └── SettingController.php
├── Http/Middleware/ForceJsonResponse.php
├── Migrations/                     # 建表迁移（幂等）
├── Models/
│   ├── KnowledgeBase.php
│   └── KnowledgeDocument.php
├── Routes/admin.php                # 后台页面路由
├── Routes/admin_api.php            # 后台 JSON 接口路由
├── Services/
│   ├── VectorGateway.php           # AI 基座 RagService 适配网关
│   ├── ModelCatalog.php            # 读取 AI 基座可用向量/重排模型
│   ├── KnowledgeBaseService.php    # 知识库 CRUD、计数刷新
│   ├── KnowledgeDocumentService.php# 文档 CRUD、文件解析、索引/重建
│   └── KnowledgeSearchService.php  # 多知识库检索合并、上下文拼装
├── Views/Admin/                    # 独立后台页面（Layui + Pear）
├── Tests/                          # 应用级测试（导出包排除）
├── doc/                            # 三类应用文档
├── Install.php                     # 安装/升级/卸载与配置同步
├── ServiceProvider.php             # 路由、视图、配置、helpers 注册
├── helpers.php                     # 全局助手函数
├── manifest.json                   # 应用清单（菜单/配置/权限）
└── icon.svg                        # 应用图标
```

### 与 AI 基座的关系

- 知识库应用不直接读写 `app_cmspro_aibase_vectors` 之外的向量存储，所有索引/检索通过 `VectorGateway` 调用 `App\Apps\CmsproAibase\Services\RagService`。
- `manifest.json` 将 `cmspro.aibase` 声明为可选依赖（`optional_app_ids`），未安装 AI 基座时应用仍可安装、后台页面可打开，但文档索引会标记失败并提示原因。
- 向量数据归属：`collection = 知识库.collection`，`consumer = cmspro.knowledge`，`biz_type = knowledge_document`，`biz_id = 文档 ID`，`document_key = kbdoc_xxx#序号`。

## 二、对外检索接口（供其它应用复用）

### 1. 助手函数（推荐）

```php
$result = cmspro_knowledge_search(
    '退换货政策是什么',
    [1, 2],                 // 知识库 ID 列表；空数组表示全部启用知识库
    [
        'limit' => 5,       // 1-20
        'min_score' => 0.0, // 0-1
        'rerank' => true,   // 不传则读取应用设置「结果重排」
        'max_context_chars' => 6000,
    ]
);

// $result = [
//   'items' => [
//     ['content' => '...', 'title' => '...', 'score' => 0.92, 'kb_id' => 1, 'kb_name' => '...',
//      'document_id' => 12, 'biz_type' => 'knowledge_document', 'biz_id' => 12,
//      'metadata' => [], 'document_status' => 'ready'],
//   ],
//   'context' => "[片段1] 标题\n内容...",
//   'count' => 1,
//   'took_ms' => 35,
// ];
```

异常处理约定：

- `InvalidArgumentException`：查询为空等参数问题。
- `RuntimeException`：AI 基座不可用或向量检索调用失败，消息可直接展示给管理员。
- 调用方应使用 `try/catch` 包裹并准备降级逻辑（如仅使用原始问题调用语言模型）。

### 2. 服务注入

```php
use App\Apps\CmsproKnowledge\Services\KnowledgeSearchService;

$result = app(KnowledgeSearchService::class)->search($question, [$kbId], ['limit' => 5]);
```

### 3. 公众号助手接入建议（尚未实施）

1. 在公众号助手设置中增加「绑定知识库」配置（多选或单选知识库 ID）。
2. 在 `MessageService::resolveReply()` 命中 AI 回复分支前，调用 `cmspro_knowledge_search()`。
3. 命中时把 `context` 拼入 `AiAssistant` 的系统提示词，并保留原有 `ai_system_prompt` 作为回复风格约束。
4. 检索失败或未命中时降级为原有直接回答，不中断公众号消息回复链路。

## 三、扩展新功能的方向

### 1. 增加文档解析器（PDF / Word / 网页）

- 在 `KnowledgeDocumentService` 新增 `extractPdf()` / `extractDocx()` 等方法，并在 `ALLOWED_EXTENSIONS` 与控制器校验中放行对应扩展名。
- 保持最终输出为纯文本字符串，再复用现有 `indexDocument()`，无需改动向量检索逻辑。
- 如解析较重，可把 `indexDocument()` 改为队列任务，并在文档状态中增加 `processing`。

### 2. 增加知识库同步来源

- 可在 `Services/` 新增 `SourceSyncService`，按来源拉取内容后调用 `KnowledgeDocumentService::create()` / `update()`。
- 已存在文档建议记录来源 ID 到文档元数据（当前 `metadata` 写入 `kb_id`，可扩展 `source_id`），用于增量更新与删除清理。

### 3. 自定义切片策略

- 当前切片长度/重叠来自应用设置，并按 `VectorGateway::ingest()` 透传 `chunk_size`、`overlap` 给 AI 基座。
- 如需按标题/段落/Markdown 标题层级切分，可在应用层预处理正文，或在 AI 基座 `RagService::split()` 增强后由本应用复用。

### 4. 新增后台菜单/权限

- 修改 `manifest.json` 的 `menus` / `permissions`，同步更新 `Routes/admin.php`、控制器 `guardPage()` 与 `adminCan()`。
- 菜单 `title` ≤50 字，权限 `code` ≤100 字，配置项 `tips` ≤255 字。
- 升级版本时同步 `manifest.json` 的 `version`、`Install.php` 的迁移兜底（如需新表/新字段）与本文档头部版本。

## 四、开发与测试约定

- 所有改动限制在 `app/Apps/CmsproKnowledge/` 白名单内，禁止修改框架核心文件。
- 应用测试位于 `Tests/`，使用 `RefreshDatabase` 与 `FakeVectorGateway` 隔离 AI 基座；运行命令：

```bash
php artisan test app/Apps/CmsproKnowledge/Tests
```

- 修改视图后需保证 `Tests/Unit/ViewStandardsTest.php` 通过：独立 HTML 页面、权限脚本、401 处理、减少动效、语义色板、Layui 下拉渲染、字段说明图标与弹窗配置等。
- 应用独立仓库提交时只 `git add` 本次涉及的具名文件，提交信息采用中文 `type(scope): subject`，不要自动 push。
- `.exportignore` 中目录必须带尾部 `/`（如 `.git/`、`Tests/`），发布前建议核对导出包不包含测试与版本库目录。

## 五、版本记录

| 版本 | 日期 | 变更说明 |
| --- | --- | --- |
| 1.0.0 | 2026-12-22 | 首个版本：知识库管理、文档管理与上传、向量索引/重建、多知识库检索测试、应用设置、权限与对外助手函数 |