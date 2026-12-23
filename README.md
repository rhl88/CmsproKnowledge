# AI知识库 应用文档

> 应用ID：`cmspro.knowledge` | 文档版本：1.5.1 | 应用版本：1.5.1 | 依赖：PHP ≥ 8.3, CmsPro ≥ 5.0.0（可选：AI基座 `cmspro.aibase`、Markdown文档 `cmspro.mddoc`、任务管理 `cmspro.taskmgr`）

- 官方地址：https://www.cmspro.cn/apps/cmspro.knowledge
- 本应用是 CmsPro v5 通用知识检索底座，基于 CMSPRO 运行，请先安装 [CMSPRO](https://www.cmspro.cn/help/2)

## 1. 应用概述

AI 知识库用于统一管理可检索资料，并为公众号助手等其它应用提供检索服务：

- **知识库与文档管理**：知识库增删改查、启停、计数统计；文档手动录入与文本文件上传（`txt / md / markdown / csv / json`，≤5MB），支持编辑、重建索引、按索引状态批量索引、删除
- **向量检索（优先）**：复用 AI 基座的 `RagService` 完成切分、向量化与余弦检索，支持指定 Embedding 模型、结果重排、最低相似度与召回数量
- **无向量模型也能用（关键词降级）**：未安装 AI 基座或未配置 Embedding 模型时，文档自动保存为「关键词模式」；检索自动降级为标题 + 正文关键词匹配并返回降级说明，也支持显式选择「仅关键词检索」
- **Markdown 文档连接器同步**：设置页「拓展功能 → Markdown 文档同步」子 Tab 采用左配置、右定时任务布局，可连接「Markdown文档（`cmspro.mddoc`）」应用，按目录树一级目录映射（默认 `系统文档`、`应用文档`，最长路径前缀优先）增量同步为知识库文档；支持手动「立即同步」与可配置定时同步（仅手动 / 每 15 分钟 / 每小时 / 每天，选择每天时可通过「执行时间」下拉指定 00:00~23:59），按内容摘要跳过未变文档，源文档删除/重命名标记「源缺失」并立即从检索排除，恢复后重新同步即可恢复；同步文档只读，知识库侧不可编辑或删除；右侧「定时任务」可一键注册到「任务管理」（`cmspro.taskmgr`）按频率调度并记录日志
- **站点内容连接器同步**：设置页「拓展功能 → 站点内容同步」子 Tab 同样采用左配置、右定时任务布局，关联系统「内容管理」的已发布内容（`contents`），按内容分类树映射到顶层分类知识库（默认全部内容规则兜底，内容下线/删除/改为草稿时标记「源缺失」并从检索排除）；支持分类映射配置、手动「立即同步」与可配置定时同步，正文自动剥离 HTML 并整合摘要、关键词；同步文档只读，修改请回内容管理；右侧「定时任务」可一键注册到「任务管理」按频率调度
- **同步设置（限流）**：设置页「拓展功能」子 Tab 同行最右侧提供「同步设置」按钮，弹窗内配置全局「同步间隔（毫秒）」，对所有同步源（Markdown 文档同步 / 站点内容同步）统一生效；每篇实际执行索引/向量化的文档处理完成后按间隔等待，避免对接的向量模型请求频率过高被拒绝（0 表示不等待，范围 0~10000；跳过未变文档不等待）
- **检索测试**：选择单个或全部启用的知识库，查看命中片段、分数、匹配词与拼装好的上下文预览；列表支持双击文档行预览详情
- **对话测试**：与 AI 基座语言模型真实对话，可选择知识库、对接机制（预检索 / 工具调用 / 关闭知识库）与回答模型，查看回复、检索方式、命中的参考资料与工具调用过程；AI 回复使用本地 marked 渲染 Markdown 并经白名单清洗
- **对外复用**：全局助手函数 `cmspro_knowledge_search()` 与 `KnowledgeSearchService`，返回统一结构（`items / context / count / took_ms / mode / fallback_reason / keyword_terms`）；`KnowledgeToolService` 提供 Function Calling 工具定义与执行器（`knowledge_search`），另有 `cmspro_knowledge_tool_definition()` / `cmspro_knowledge_tool_run()` 助手函数
- **权限与设置**：后台菜单 4 项、权限码 12 项，配置组 1 个（向量模型、结果重排、切片长度、片段重叠、召回数量）

## 2. 应用截图

> 截图来源：官方应用页 `https://www.cmspro.cn/apps/cmspro.knowledge`（当前尚未上架，暂无截图）。

## 3. 目录结构

```
CmsproKnowledge/
├── Config/retrieval.php                 # 默认配置（向量模型、重排、切片、召回）
├── Console/Commands/                      # 定时同步命令（供任务管理调度）
│   ├── MddocSyncCommand.php              # knowledge:mddoc-sync
│   └── ContentSyncCommand.php            # knowledge:content-sync
├── Controllers/Admin/                    # 后台页面与 JSON 接口控制器
│   ├── Concerns/AdminApi.php             # 统一响应、权限、分页工具
│   ├── KnowledgeBaseController.php
│   ├── KnowledgeDocumentController.php
│   ├── ConnectorController.php           # 拓展功能：Markdown 文档 / 站点内容连接器接口
│   ├── SearchController.php
│   └── SettingController.php
├── Http/Middleware/ForceJsonResponse.php
├── Migrations/                           # 建表迁移（幂等，app_cmspro_knowledge_ 前缀）
├── Models/
│   ├── KnowledgeBase.php
│   ├── KnowledgeConnector.php
│   ├── KnowledgeConnectorRule.php
│   └── KnowledgeDocument.php
├── Routes/
│   ├── admin.php                         # 后台页面路由
│   └── admin_api.php                     # 后台 JSON 接口路由
├── Services/
│   ├── VectorGateway.php                 # AI 基座 RagService 适配网关
│   ├── ModelCatalog.php                  # 读取 AI 基座可用向量/重排模型
│   ├── KnowledgeBaseService.php          # 知识库 CRUD、计数刷新
│   ├── KnowledgeDocumentService.php      # 文档 CRUD、文件解析、索引/重建
│   ├── KnowledgeSearchService.php        # 向量检索 + 关键词降级检索、上下文拼装
│   ├── KnowledgeChatService.php          # 对话测试：预检索 / 工具调用 / 纯 AI 对话
│   ├── MarkdownSourceAdapter.php         # Markdown 文档来源适配（目录树/正文/存在性）
│   ├── MarkdownSyncService.php           # 连接器映射、增量/分批同步、定时任务与源缺失标记
│   ├── ContentSourceAdapter.php          # 内容管理来源适配（顶层分类、已发布内容/存在性）
│   ├── ContentSyncService.php            # 站点内容映射、增量/分批同步、定时任务与源缺失标记
│   ├── ConnectorSchedule.php             # 连接器定时规则（每天执行时间判断与 Cron 换算）
│   ├── ConnectorTaskService.php          # 连接器自动同步注册/更新到任务管理（Cron 按频率与每天时间换算）
│   └── KnowledgeToolService.php          # Function Calling 工具定义/执行与知识库下拉选项
├── Tests/                                # 应用功能测试（导出包排除）
├── Views/Admin/                          # 独立后台页面（Layui + Pear）
│   ├── bases/ documents/ search/ settings/
│   └── partials/
├── doc/                                  # 三类应用文档
├── Install.php                           # 安装/升级/卸载与配置同步
├── ServiceProvider.php                   # 路由、视图、配置、helpers 注册
├── helpers.php                           # 全局助手函数
├── manifest.json                         # 应用元数据唯一声明源
├── .exportignore                         # 导出排除规则
└── icon.svg                              # 应用图标
```

## 4. 应用文档

| 文档 | 说明 |
|------|------|
| [CmsPro-AI知识库-特性清单.md](doc/CmsPro-AI知识库-特性清单.md) | 功能清单、双模式检索说明、数据表与版本边界 |
| [CmsPro-AI知识库-使用指南.md](doc/CmsPro-AI知识库-使用指南.md) | 安装、配置、操作流程、接口一览与常见问题 |
| [CmsPro-AI知识库-扩展指南.md](doc/CmsPro-AI知识库-扩展指南.md) | 对外接口、大模型工具调用接入、扩展方向与测试约定 |