# CmsPro AI 知识库 · 特性清单

| 项目 | 内容 |
| --- | --- |
| 应用名称 | AI知识库 |
| 应用版本 | 1.0.0 |
| 应用 ID | `cmspro.knowledge` |
| 文档更新日期 | 2026-12-22 |
| 适用框架 | CmsPro v5（Laravel 13.8 + PHP 8.3） |

## 一、应用定位

AI 知识库是 CMSPRO 的通用知识检索底座，负责资料管理、文本切分、向量化、语义检索与对外检索服务。底层向量存储与余弦检索复用「AI基座（`cmspro.aibase`）」的 `RagService`，不重复实现向量引擎，便于统一维护模型、用量与密钥。

典型接入场景：

- 公众号助手 AI 自动回复：用户问题先检索知识库，命中片段拼装上下文后再交给语言模型回答。
- AI 软文 / 客服话术生成：指定知识库召回产品资料，减少模型臆造。
- 其它 CMSPRO 应用：通过助手函数或检索服务按知识库 ID 获取片段与上下文。

## 二、功能清单

### 1. 知识库管理

- 知识库列表：按名称/说明关键词、启用状态筛选，分页展示文档数与片段数。
- 新增 / 编辑：名称（≤100 字）、说明（≤500 字）、启用状态。
- 启停切换：停用后不参与默认检索，但保留文档与向量数据。
- 删除：同步删除知识库下全部文档记录，并清理对应向量集合。
- 每个知识库自动生成唯一集合标识 `kb_xxxxxxxxxxxxxxxx`，作为 AI 基座向量表的 `collection` 隔离不同知识库。

### 2. 文档管理

- 文档列表：按知识库、标题关键词、索引状态（已索引 / 待索引 / 索引失败）筛选。
- 手动录入：标题 + 正文，保存后立即切分并建立向量索引。
- 文件上传：支持 `txt / md / markdown / csv / json` 文本格式，单文件 ≤5MB，文档标题默认取文件名。
- 编辑：可修改所属知识库、标题、正文；切换知识库时清理旧集合向量并重新索引，同时刷新两个知识库计数。
- 重建索引：索引失败（如 AI 基座未配置向量模型）时文档原文仍保留，修复 AI 基座后可一键重建。
- 删除：同时清理该文档在 AI 基座向量表中的全部片段。
- 索引状态：`ready` 已索引、`pending` 待索引、`failed` 索引失败（保存 `error_message` 方便排查）。

### 3. 检索测试

- 选择单个知识库或全部启用知识库，输入自然语言问题执行向量检索。
- 返回命中片段：标题、所属知识库、文档 ID、相似度分数、片段内容。
- 返回拼装上下文预览（由 AI 基座 `RagService::buildContext()` 生成），可直接作为提示词参考资料。
- 支持通过接口传入 `limit`、`min_score`、`rerank` 等检索参数。

### 4. 应用设置

- 向量模型：可从 AI 基座已启用的 Embedding 模型中选择，留空跟随 AI 基座默认向量模型。
- 结果重排：开启后检索调用 AI 基座重排模型，未配置重排模型时由 AI 基座自动降级为向量排序。
- 切片长度：默认 800 字符，可调 100 ~ 4000。
- 片段重叠：默认 100 字符，可调 0 ~ 500。
- 召回数量：默认 5，可调 1 ~ 20。

### 5. 权限与菜单

- 后台菜单：AI知识库 → 知识库 / 文档管理 / 检索测试 / 应用设置。
- 权限码：
  - `cmspro.knowledge.manage`：应用总控（等同拥有全部模块权限）
  - `cmspro.knowledge.base.view / create / edit / delete`
  - `cmspro.knowledge.document.view / create / edit / delete / reindex`
  - `cmspro.knowledge.search.query`
  - `cmspro.knowledge.settings.manage`

### 6. 对外复用能力

- 全局助手函数 `cmspro_knowledge_search(string $query, array $kbIds = [], array $options = [])`。
- 可直接解析服务：`KnowledgeSearchService::search()`、`KnowledgeBaseService`、`KnowledgeDocumentService`。
- 返回结构统一：`items`（片段数组）、`context`（拼装上下文）、`count`、`took_ms`。

## 三、数据表

| 表名 | 用途 |
| --- | --- |
| `app_cmspro_knowledge_bases` | 知识库主表：名称、说明、向量集合标识、启停状态、文档/片段计数 |
| `app_cmspro_knowledge_documents` | 文档表：所属知识库、标题、来源类型、原文、内容摘要、文档向量标识、索引状态、片段数、错误信息 |

向量片段保存在 AI 基座的 `app_cmspro_aibase_vectors`，通过 `collection + consumer(cmspro.knowledge) + biz_type(knowledge_document) + biz_id(文档 ID)` 关联。

## 四、当前版本边界

- 仅支持纯文本类文件上传，PDF / Word / 图片 OCR 尚未内置，后续可作为扩展能力接入。
- 文档索引为同步执行，超长文档保存/重建时请求耗时取决于向量模型速度。
- 同时检索多个知识库时，会按知识库集合分别执行向量检索后合并排序，知识库数量较多时耗时会线性增加。
- 依赖 AI 基座提供可用的 Embedding 模型；AI 基座未启用时文档仍可保存，但状态为索引失败。