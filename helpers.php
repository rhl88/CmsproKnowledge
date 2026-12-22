<?php

use App\Models\ConfigGroup;
use App\Models\ConfigItem;

if (! function_exists('cmspro_knowledge_config')) {
    /**
     * 读取 AI 知识库配置项（优先读取后台保存值，缺省回退 Config/retrieval.php）
     */
    function cmspro_knowledge_config(string $key, mixed $default = null): mixed
    {
        $defaults = (array) config('apps.cmspro.knowledge', []);
        $fallback = array_key_exists($key, $defaults) ? $defaults[$key] : $default;

        try {
            if (! class_exists(ConfigItem::class)) {
                return $fallback;
            }

            $code = 'app_cmspro_knowledge_' . $key;
            $item = ConfigItem::where('code', $code)->first();

            if ($item === null) {
                return $fallback;
            }

            return $item->value !== null && $item->value !== '' ? $item->value : $fallback;
        } catch (\Throwable $e) {
            return $fallback;
        }
    }
}

if (! function_exists('cmspro_knowledge_setting')) {
    /**
     * cmspro_knowledge_config 的语义别名（供服务层与外部应用调用）
     */
    function cmspro_knowledge_setting(string $key, mixed $default = null): mixed
    {
        return cmspro_knowledge_config($key, $default);
    }
}

if (! function_exists('cmspro_knowledge_search')) {
    /**
     * 供其它应用复用的知识库检索快捷入口
     *
     * @param array<int,int> $kbIds 指定知识库 ID；为空则检索全部启用知识库
     * @param array<string,mixed> $options limit / min_score / rerank / max_context_chars / mode(auto|keyword)
     * @return array{items:array<int,array<string,mixed>>,context:string,count:int,took_ms:int,mode:string,fallback_reason:string,keyword_terms:array<int,string>}
     */
    function cmspro_knowledge_search(string $query, array $kbIds = [], array $options = []): array
    {
        /** @var \App\Apps\CmsproKnowledge\Services\KnowledgeSearchService $service */
        $service = app(\App\Apps\CmsproKnowledge\Services\KnowledgeSearchService::class);

        return $service->search($query, $kbIds, $options);
    }
}

if (! function_exists('cmspro_knowledge_tool_definition')) {
    /**
     * 供其它应用注册给对话模型的 tools 定义（OpenAI 形状）
     *
     * @return array<string,mixed>
     */
    function cmspro_knowledge_tool_definition(): array
    {
        /** @var \App\Apps\CmsproKnowledge\Services\KnowledgeToolService $service */
        $service = app(\App\Apps\CmsproKnowledge\Services\KnowledgeToolService::class);

        return $service->definition();
    }
}

if (! function_exists('cmspro_knowledge_tool_run')) {
    /**
     * 执行知识库工具调用（Function Calling 的 executor 入口）
     *
     * @param array<string,mixed> $arguments
     * @return array<string,mixed>
     */
    function cmspro_knowledge_tool_run(string $name, array $arguments): array
    {
        /** @var \App\Apps\CmsproKnowledge\Services\KnowledgeToolService $service */
        $service = app(\App\Apps\CmsproKnowledge\Services\KnowledgeToolService::class);

        return $service->run($name, $arguments);
    }
}