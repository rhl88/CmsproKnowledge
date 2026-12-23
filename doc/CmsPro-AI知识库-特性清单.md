# CmsPro AI 知识库 · 特性清单

| 项目 | 内容 |
| --- | --- |
| 应用名称 | AI知识库 |
| 应用版本 | 1.2.4 |
| 应用 ID | `cmspro.knowledge` |
| 文档更新日期 | 2026-12-23 |
| 适用框架 | CmsPro v5（Laravel 13.8 + PHP 8.3） |

## 一、应用定位

AI 知识库是 CMSPRO 的通用知识检索底座，负责资料管理、文本切分、向量化、语义检索与对外检索服务。底层向量存储与余弦检索复用「AI基座（`cmspro.aibase`）」的 `RagService`，不重复实现向量引擎，便于统一维护模型、用量与密钥。

**双模式可用**：未安装 AI 基座或未配置向量模型时，知识库仍可正常管理、保存与上传文档，文档自动进入「关键词模式」；检索会自动降级为关键词匹配（标题 + 正文），无需任何向量模型即可使用。配置向量模型后执行「重建索引」，即可切换为语义向量检索。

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

- 文档列表：按知识库、标题关键词、索引状态（已索引 / 关键词模式 / 待索引 / 索引失败）筛选。
- 手动录入：标题 + 正文，保存后立即切分并建立向量索引；无可用向量模型时自动保存为「关键词模式」。
- 文件上传：支持 `txt / md / markdown / csv / json` 文本格式，单文件 ≤5MB，文档标题默认取文件名。
- 编辑：可修改所属知识库、标题、正文；切换知识库时清理旧集合向量并重新索引，同时刷新两个知识库计数。
- 重建索引：索引失败（如向量服务异常）或无向量模型时文档原文仍保留，配置好 AI 基座后可一键重建为向量索引。
- 删除：同时清理该文档在 AI 基座向量表中的全部片段。
- 索引状态：`ready` 已索引、`keyword` 关键词模式（不调用向量模型，原文可被关键词检索命中；无可用向量模型或向量模型不支持 Embedding 协议时自动进入）、`pending` 待索引、`failed` 索引失败（保存 `error_message` 方便排查）。

### 3. 检索测试

- 选择单个知识库或全部启用知识库，输入自然语言问题执行检索。
- 检索方式可选「自动（优先向量，缺失时关键词）」或「仅关键词检索」。
- 自动降级：自动模式下 AI 基座向量能力可用则走向量检索（可选重排）；未安装/未配置向量模型，或向量检索调用异常时，自动降级为关键词检索并在结果中返回降级原因，不抛错、不中断。
- 关键词检索：从问题中提取分词与中文二元组（过滤常见停用词），按标题 3 倍权重 + 正文命中次数评分，命中词项覆盖率占 65%、词频强度占 35%，按分数倒序返回；不依赖 AI 基座与向量表。
- 返回命中片段：标题、所属知识库、文档 ID、分数、片段内容、匹配方式（`match_type`: vector / keyword）。
- 返回拼装上下文预览（向量模式由 AI 基座 `RagService::buildContext()` 生成，关键词模式按相同格式拼装），可直接作为提示词参考资料。
- 支持通过接口传入 `limit`、`min_score`、`rerank`、`mode` 等检索参数。

### 3.1 对话测试（检索测试页 Tab）

- 真实调用 AI 基座语言模型进行多轮对话，验证知识库对接后的实际回答效果。
- 知识库范围：单个知识库或全部启用知识库；选择范围后在工具调用模式下也会强制收窄到所选知识库。
- 对接机制：预检索（先检索再拼入系统提示词）、工具调用（注册 `knowledge_search` 工具由模型按需调用，失败自动回退预检索并提示）、关闭知识库（普通 AI 对话，便于对比）。
- 可选回答模型（默认跟随 AI 基座默认模型）、自定义系统提示词、发送历史消息（最近 12 条，仅 user / assistant）。
- 返回 AI 回复、实际机制、检索方式、命中资料数、工具调用次数与耗时；命中资料以参考资料列表展示，并保留降级说明。
- AI 回复使用本地 `CmsProUi/component/marked/marked.min.js` 渲染 Markdown，并经标签/属性白名单清洗后展示；用户消息保持纯文本。
- 接口：`POST /api/admin/cmspro/knowledge/chat`，沿用 `cmspro.knowledge.search.query` 权限。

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
- Function Calling 工具服务 `KnowledgeToolService`：`definition()` 返回工具定义（名称 `knowledge_search`，参数 `query` / `kb_ids` / `limit`），`run($name, $arguments)` 执行检索并返回精简片段、`context`、`mode` 与提示；助手函数 `cmspro_knowledge_tool_definition()` / `cmspro_knowledge_tool_run()`；`kbOptions()` 提供知识库下拉选项。
- 可直接解析服务：`KnowledgeSearchService::search()`、`KnowledgeBaseService`、`KnowledgeDocumentService`。
- 返回结构统一：`items`（片段数组）、`context`（拼装上下文）、`count`、`took_ms`、`mode`（`vector` / `keyword` / `none`）、`fallback_reason`（降级原因，正常向量检索为空字符串）、`keyword_terms`（关键词模式实际使用的词项）。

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
- 无向量模型时使用关键词检索：按字面词项匹配，无法理解同义词与语义近似，召回质量低于向量检索；需要语义检索时请配置 Embedding 模型并重建索引。
- 关键词检索为应用层 LIKE 查询 + PHP 评分，候选文档上限 200 篇，适合中小规模知识库；大规模数据后续可切换为数据库全文索引或向量模型。
- 向量服务可用但调用异常时文档状态仍为 `failed`，需排查后重建索引；该情况不会自动转为关键词模式，以保证异常可见。