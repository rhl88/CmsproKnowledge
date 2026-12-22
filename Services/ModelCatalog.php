<?php

namespace App\Apps\CmsproKnowledge\Services;

use Illuminate\Support\Facades\Schema;

/**
 * AI 基座向量 / 重排模型目录读取
 *
 * 仅做只读查询，供设置页「向量模型」下拉与检索服务选择模型使用；
 * AI 基座未安装或数据表不存在时返回仅含默认项的选项，不抛异常。
 */
class ModelCatalog
{
    /**
     * @return array<string,string>
     */
    public function embeddingOptions(string $current = ''): array
    {
        return $this->options('embedding', 'AI 基座默认向量模型', $current);
    }

    /**
     * @return array<string,string>
     */
    public function options(string $type, string $defaultLabel, string $current = ''): array
    {
        $options = ['' => $defaultLabel];
        $modelClass = \App\Apps\CmsproAibase\Models\Model::class;
        $providerClass = \App\Apps\CmsproAibase\Models\Provider::class;

        if (! class_exists($modelClass) || ! class_exists($providerClass) || ! Schema::hasTable('app_cmspro_aibase_models')) {
            return $this->appendCurrent($options, $current);
        }

        try {
            $models = $modelClass::with('provider')
                ->where('type', $type)
                ->where('status', 1)
                ->whereHas('provider', fn ($q) => $q->where('status', 1))
                ->orderBy(
                    $providerClass::select('sort')
                        ->whereColumn('app_cmspro_aibase_providers.id', 'app_cmspro_aibase_models.provider_id'),
                    'asc'
                )
                ->orderBy('sort')
                ->orderBy('id')
                ->get();

            foreach ($models as $model) {
                $key = trim((string) $model->model_key);
                if ($key === '' || isset($options[$key])) {
                    continue;
                }

                $name = trim((string) $model->name);
                $label = $name !== '' && $name !== $key ? $name . '（' . $key . '）' : $key;
                $providerName = trim((string) optional($model->provider)->name);
                if ($providerName !== '') {
                    $label .= ' · ' . $providerName;
                }

                $options[$key] = $label;
            }
        } catch (\Throwable) {
            // AI 基座数据异常时不阻塞知识库设置页，仅保留默认项
        }

        return $this->appendCurrent($options, $current);
    }

    /**
     * @param array<string,string> $options
     * @return array<string,string>
     */
    protected function appendCurrent(array $options, string $current): array
    {
        $current = trim($current);
        if ($current !== '' && ! isset($options[$current])) {
            $options[$current] = $current . '（当前配置，AI 基座中不可用）';
        }

        return $options;
    }
}