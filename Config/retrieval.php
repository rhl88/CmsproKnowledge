<?php

/**
 * AI 知识库 · 默认配置
 *
 * 与 manifest.json 的 retrieval_settings 配置组保持一致；
 * 实际生效值由 Install 同步到框架配置表，运行时通过 cmspro_knowledge_setting() 读取。
 */

return [
    // 向量模型（空字符串表示跟随 AI 基座默认向量模型）
    'embedding_model' => '',
    // 是否调用重排模型（1 开启 / 0 关闭）
    'rerank_enabled' => '0',
    // 切片长度（字符）
    'chunk_size' => '800',
    // 相邻切片重叠字符数
    'chunk_overlap' => '100',
    // 默认召回片段数量
    'default_limit' => '5',
];