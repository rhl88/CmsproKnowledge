# CmsPro AI 知识库 · 扩展指南

| 项目 | 内容 |
| --- | --- |
| 应用名称 | AI知识库 |
| 应用版本 | 1.5.2 |
| 应用 ID | `cmspro.knowledge` |
| 文档更新日期 | 2026-12-23 |

## 一、架构概览

```
app/Apps/CmsproKnowledge
├── Config/retrieval.php            # 默认配置（向量模型、重排、切片、召回）
├── Console/Commands/               # 定时同步命令（供任务管理调度）
│   ├── MddocSyncCommand.php        # knowledge:mddoc-sync
│   └── ContentSyncCommand.php      # knowledge:content-sync
├── Controllers/Admin/              # 后台页面与 JSON 接口控制器
│   ├── Concerns/AdminApi.php       # 统一响应、权限、分页工具
│   ├── KnowledgeBaseController.php
│   ├── KnowledgeDocumentController.php
│   ├── ConnectorController.php     # 拓展功能：Markdown 文档连接器接口
│   ├── SearchController.php
│   └── SettingController.php
├── Http/Middleware/ForceJsonResponse.php
├── Migrations/                     # 建表迁移（幂等）
├── Models/
│   ├── KnowledgeBase.php
│   ├── KnowledgeConnector.php
│   ├── KnowledgeConnectorRule.php
│   └── KnowledgeDocument.php
├── Routes/admin.php                # 后台页面路由
├── Routes/admin_api.php            # 后台 JSON 接口路由
├── Services/
│   ├── VectorGateway.php           # AI 基座 RagService 适配网关
│   ├── ModelCatalog.php            # 读取 AI 基座可用向量/重排模型
│   ├── KnowledgeBaseService.php    # 知识库 CRUD、计数刷新
│   ├── KnowledgeDocumentService.php# 文档 CRUD、文件解析、索引/重建
│   ├── KnowledgeSearchService.php  # 多知识库检索合并、关键词降级、上下文拼装
│   ├── KnowledgeChatService.php    # 对话测试：预检索 / 工具调用 / 纯 AI 对话
│   ├── MarkdownSourceAdapter.php   # Markdown 文档来源适配（目录树/正文/存在性）
│   ├── MarkdownSyncService.php     # Markdown 连接器：映射、分批同步、定时任务与源缺失标记
│   ├── ContentSourceAdapter.php    # 内容管理来源适配（顶层分类/已发布内容/存在性）
│   ├── ContentSyncService.php      # 站点内容连接器：映射、分批同步、定时任务与源缺失标记
│   ├── ConnectorSchedule.php       # 连接器定时规则（每天执行时间判断与 Cron 换算）
│   ├── ConnectorTaskService.php    # 连接器自动同步注册/更新到任务管理（按频率与每天时间换算 Cron）
│   └── KnowledgeToolService.php    # Function Calling 工具定义/执行与知识库下拉选项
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
- 无可用向量模型时文档保存为「关键词模式」（`keyword`）而非失败，原文仍可被关键词检索命中。`VectorGateway::available()` 会校验解析出的模型类型必须为 `embedding`，避免把语言模型误当向量模型调用。
- `VectorGateway::available()` 为 true 但 `ingest()` 抛异常时：若异常为向量模型不支持 Embedding 协议（如 `Protocol conversion is not supported`），降级为「关键词模式」并写入降级原因；其余向量服务故障仍标记「索引失败」（`failed`）并写入 `error_message`，便于暴露异常。
- 检索时：`mode=auto` 且网关可用 → 向量检索；网关不可用或向量检索抛异常 → 自动降级关键词检索并返回 `fallback_reason`；`mode=keyword` → 始终关键词检索。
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
        'mode' => 'auto',   // auto(默认)：向量优先，不可用/异常时降级关键词；keyword：仅关键词
    ]
);

// $result = [
//   'items' => [
//     ['content' => '...', 'title' => '...', 'score' => 0.92, 'kb_id' => 1, 'kb_name' => '...',
//      'document_id' => 12, 'biz_type' => 'knowledge_document', 'biz_id' => 12,
//      'metadata' => [], 'document_status' => 'ready', 'match_type' => 'vector'],
//   ],
//   'context' => "[片段1] 标题\n内容...",
//   'count' => 1,
//   'took_ms' => 35,
//   'mode' => 'vector',          // vector / keyword / none（无启用知识库）
//   'fallback_reason' => '',     // 降级原因；正常向量检索为空字符串
//   'keyword_terms' => [],       // 关键词模式实际使用的词项
// ];
```

异常处理约定：

- `InvalidArgumentException`：查询为空等参数问题。
- 正常检索不会再因为缺少向量模型而抛异常，会自动降级为关键词检索（看 `mode` 与 `fallback_reason` 即可判断）。
- 查询异常（如数据库故障）仍会抛出，调用方应使用 `try/catch` 包裹并准备最终降级（如仅用原始问题调用语言模型）。

### 2. 让纯文本大模型“用上”向量检索（工具调用机制）

普通对话模型本身不能直接计算向量，但可以通过 **Function Calling（工具调用）** 使用向量能力：

1. 在知识库应用暴露一个工具（如 `knowledge_search(query, kb_ids)`），底层调用 `KnowledgeSearchService::search()`。
2. 对话请求把工具描述与参数 schema 一起发给模型；模型判断需要查资料时返回工具调用指令。
3. 应用执行检索，把返回的 `items` / `context` 作为工具结果回传模型，模型基于资料生成最终回答。
4. CMSPRO 的 AI 基座已提供 `Ai::for($consumer, $scene)->tools($input, $tools, $executor, $options)` 与 `streamTools()`（内部走 `AiManager::tools()`），可直接复用；`CmsproAibase\Services\RagService` 亦提供 `search()` / `buildContext()`。

**本应用已落地工具服务** `KnowledgeToolService`（`Services/KnowledgeToolService.php`）：

```php
use App\Apps\CmsproKnowledge\Services\KnowledgeToolService;

$toolService = app(KnowledgeToolService::class);
$definition = $toolService->definition(); // ['type' => 'function', 'function' => ['name' => 'knowledge_search', ...]]
$result = $toolService->run('knowledge_search', ['query' => '退换货政策', 'limit' => 3]);
// 返回：query / count / mode / fallback_reason / items(title,content,score,kb_name,match_type) / context / hint
```

- 助手函数快捷入口：`cmspro_knowledge_tool_definition()`、`cmspro_knowledge_tool_run($name, $arguments)`。
- 公众号助手已接入两种机制：`prefetch`（应用预检索）与 `tools`（Function Calling），并在工具失败时回退预检索；后台可选择知识库范围，模型传入的 `kb_ids` 会被强制收窄到配置范围。
- 工具执行不要求向量模型：检索服务自动在向量可用时走向量、否则走关键词匹配。

这样即使对话模型是纯文本模型，也能“按需调用”向量检索；若所用模型不支持工具调用，则退回到“应用侧先检索、再把 context 拼进系统提示词”的预检索方案（与下方公众号助手接入建议一致）。两种方案都不要求对话模型本身具备向量能力。

### 3. 服务注入

```php
use App\Apps\CmsproKnowledge\Services\KnowledgeSearchService;

$result = app(KnowledgeSearchService::class)->search($question, [$kbId], ['limit' => 5]);
```

### 4. 公众号助手接入建议（尚未实施）

1. 在公众号助手设置中增加「绑定知识库」配置（多选或单选知识库 ID）。
2. 在 `MessageService::resolveReply()` 命中 AI 回复分支前，调用 `cmspro_knowledge_search()`。
3. 命中时把 `context` 拼入 `AiAssistant` 的系统提示词，并保留原有 `ai_system_prompt` 作为回复风格约束。
4. 检索失败或未命中时降级为原有直接回答，不中断公众号消息回复链路。

## 三、扩展新功能的方向

### 1. 增加文档解析器（PDF / Word / 网页）

- 在 `KnowledgeDocumentService` 新增 `extractPdf()` / `extractDocx()` 等方法，并在 `ALLOWED_EXTENSIONS` 与控制器校验中放行对应扩展名。
- 保持最终输出为纯文本字符串，再复用现有 `indexDocument()`，无需改动向量检索逻辑。
- 如解析较重，可把 `indexDocument()` 改为队列任务，并在文档状态中增加 `processing`。

### 2. 增加知识库同步来源（已实现 Markdown 文档连接器）

- 参考 `MarkdownSourceAdapter` + `MarkdownSyncService` 结构：来源适配器负责列文件/读正文/校验存在性，同步服务负责路径前缀映射、`document_key` 稳定标识、内容摘要增量跳过、分批断点与源缺失标记。
- 新增来源时可在 `app_cmspro_knowledge_connectors.type` 扩展连接器类型，并复用 `KnowledgeDocumentService::indexDocument()` 与 `VectorGateway::forgetDocument()`；同步文档建议在 `source_type` 标识来源并在 `isReadOnly()` 中纳入只读保护。
- 定时任务复用 `ServiceProvider::registerSchedule()` 的 `Schedule::call()` 模式；映射规则沿用 `app_cmspro_knowledge_connector_rules`，按最长路径前缀匹配。
- 连接器配置通过 `GET/POST /api/admin/cmspro/knowledge/connectors/{type}*` 管理，设置页顶部「拓展功能」Tab 下的对应子 Tab 承载 UI（左侧配置 + 右侧定时任务）；同步进度与状态展示在左侧同步配置卡片。
- 如需把自动同步注册到任务管理（`cmspro.taskmgr`）：新增连接器类型时在 `ConnectorTaskService::DEFINITIONS` 补充任务名称、Artisan 命令、超时与说明，调度规则统一由 `ConnectorSchedule` 维护：`cronFor($frequency, $syncTime)` 负责频率 + 每天执行时间（`sync_time` HH:MM）到 Cron 的换算，`isDue()` 负责内建调度的到期判断；新增每天时间粒度时同步扩展 `sync_time` 校验与设置页下拉。新增对应命令（调用同步服务的 `runScheduled(true, 240)`，强制忽略频率节流但保留「仅手动不同步」约束）；控制器通过 `GET /connectors/{type}/task` 与 `POST /connectors/{type}/task/register` 暴露状态与注册/更新接口，重复注册会复用同名同命令任务并更新执行周期。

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
| 1.1.0 | 2026-12-22 | 无向量模型可用：无 Embedding 时文档进入「关键词模式」，检索自动降级为关键词匹配并返回降级说明；检索接口新增 `mode` 参数；补充工具调用机制扩展说明；补齐 README |
| 1.2.0 | 2026-12-22 | 新增 `KnowledgeToolService` 工具定义/执行器与 `kbOptions()`，提供 `cmspro_knowledge_tool_definition()` / `cmspro_knowledge_tool_run()` 助手函数；公众号助手已接入预检索与工具调用两种机制 |
| 1.2.1 | 2026-12-23 | 文档管理列表支持双击文档行弹出详情预览（基本信息、索引状态、失败原因与完整正文） |
| 1.2.2 | 2026-12-23 | 检索测试页新增「对话测试」Tab：调用 AI 基座语言模型真实对话，支持预检索 / 工具调用 / 关闭知识库三种机制、模型选择、系统提示词、多轮历史与参考资料 / 工具调用过程展示；新增 `KnowledgeChatService` 与 `POST /api/admin/cmspro/knowledge/chat` |
| 1.2.3 | 2026-12-23 | 对话测试 AI 回复接入本地 `marked` 渲染 Markdown（标题、列表、加粗、代码块、表格、引用、链接），渲染结果经白名单清洗防 XSS，用户消息保持纯文本 |
| 1.2.4 | 2026-12-23 | 重建索引时校验向量模型类型必须为 `embedding`；上游返回 `Protocol conversion is not supported` 等协议不支持错误时降级为关键词检索并记录原因，不再保存为索引失败 |
| 1.2.5 | 2026-12-23 | 上传文档支持一次选择多个文件，全部完成后汇总成功与失败数量；部分失败时保留失败原因并刷新列表 |
| 1.2.6 | 2026-12-23 | 对话测试发送消息后改为对话内进度气泡：用户消息立即上屏，AI 气泡按机制展示阶段进度与已用时，完成后原地替换为回复，移除全屏加载遮罩 |
| 1.2.7 | 2026-12-23 | 新增 Markdown 文档连接器同步：设置页右侧「拓展功能」面板支持按目录一级映射（默认系统文档 / 应用文档，最长路径前缀优先）增量同步 `CmsproMddoc` 文档，支持手动分批「立即同步」与可配置定时同步；同步文档只读、源缺失自动标记并排除检索；新增连接器状态/规则表与连接器 API |
| 1.2.8 | 2026-12-23 | 文档管理「上传文档」右侧新增「批量索引」：弹窗按索引状态（待索引 / 索引失败 / 关键词模式 / 已索引强制重建 / 全部可索引）批量重建，支持按当前知识库过滤、游标分批与进度/失败统计；新增 `POST /api/admin/cmspro/knowledge/documents/batch-reindex` 与 `KnowledgeDocumentService::batchReindex()` |
| 1.2.9 | 2026-12-23 | 修复大知识库对话测试内存耗尽：关键词检索改为先取候选文档 ID 再每批 5 篇加载正文评分，避免一次载入最多 200 篇大文档；同步 AI 基座 1.4.21 将向量检索改为分块扫描并仅保留高分候选 |
| 1.3.0 | 2026-12-23 | 设置页「拓展功能」新增站点内容连接器：关联系统内容管理 `contents` 已发布内容，按顶层内容分类映射（`*` + `category:{id}`）到知识库，HTML 转纯文本并整合摘要/关键词，支持手动分批与定时同步、源缺失标记、检索实时排除与只读保护；新增内容连接器 API 与 `ContentSourceAdapter` / `ContentSyncService` |
| 1.3.1 | 2026-12-23 | 优化应用设置页布局：取消左右分栏，改为顶部 Tab「检索设置」+「拓展功能」；「拓展功能」内部以子 Tab 展示「Markdown 文档同步」与「站点内容同步」，保存设置栏仅在「检索设置」显示 |
| 1.4.0 | 2026-12-23 | 拓展功能子 Tab 内改为左右布局（左侧同步配置、右侧定时任务）：自动同步频率移至右侧，并新增「任务管理注册」，可将连接器自动同步一键注册/更新到任务管理（`cmspro.taskmgr`），按频率换算 Cron、重复注册更新执行周期；新增 `knowledge:mddoc-sync` / `knowledge:content-sync` 命令、`ConnectorTaskService` 及任务状态/注册接口；未安装任务管理或仅手动同步时给出禁用/提示 |
| 1.4.1 | 2026-12-23 | 「每天」自动同步新增「执行时间」下拉（时 00~23、分 00~59），连接器表新增 `sync_time` 字段（默认 `00:00`）：内建调度改为到达当天执行时间且当天未执行才触发，任务管理注册 Cron 同步按所选时间生成（如 08:30 → `30 8 * * *`）；保存配置支持 `sync_time` 校验；新增 `ConnectorSchedule` |
| 1.5.0 | 2026-12-23 | 设置页拓展功能子 Tab 标题栏同行最右侧新增「同步设置」按钮与弹窗：配置每篇同步间隔（毫秒，0~10000），连接器表新增 `sync_interval_ms` 字段；同步批次对实际执行索引/向量化的文档按间隔等待，降低向量模型请求频率避免被限流 |
| 1.5.1 | 2026-12-23 | 同步设置改为全局单一「同步间隔」规则，去掉同步来源选择并统一应用到全部同步源；新增 `GET/POST /connectors/sync-settings` 接口（旧连接器路径同步兼容为全局读写）；隐藏拓展子 Tab 右侧多余的 `.layui-tab-bar` 滚动箭头 |
| 1.5.2 | 2026-12-23 | 修复设置页拓展功能「同步配置」下拉框被下方保存配置/立即同步按钮及滚动容器遮挡的问题：取消 `.connector-rules` 的滚动裁切，并提升展开状态的下拉框层级 |