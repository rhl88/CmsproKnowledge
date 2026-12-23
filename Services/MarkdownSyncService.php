<?php

namespace App\Apps\CmsproKnowledge\Services;

use App\Apps\CmsproKnowledge\Models\KnowledgeBase;
use App\Apps\CmsproKnowledge\Models\KnowledgeConnector;
use App\Apps\CmsproKnowledge\Models\KnowledgeConnectorRule;
use App\Apps\CmsproKnowledge\Models\KnowledgeDocument;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Markdown 文档连接器同步服务
 *
 * 职责：
 * 1. 维护连接器配置（同步频率）与目录映射规则（默认：系统文档、应用文档）
 * 2. 扫描 CmsproMddoc 文档树，按「最长路径前缀优先」映射到知识库
 * 3. 按内容摘要增量同步：新增/更新/跳过不变文档；源文件消失标记「源缺失」而不物理删除
 * 4. 分批处理（默认每批 25 篇），支持设置页「立即同步」连续调用与定时任务断点续跑
 */
class MarkdownSyncService
{
    public const TYPE_MDDOC = KnowledgeConnector::TYPE_MDDOC;

    public const BATCH_SIZE = 25;

    public const DEFAULT_RULES = [
        '系统文档',
        '应用文档',
    ];

    public const FREQUENCY_OPTIONS = [
        0 => '仅手动同步',
        15 => '每 15 分钟',
        60 => '每小时',
        1440 => '每天',
    ];

    public function __construct(
        private readonly MarkdownSourceAdapter $adapter,
        private readonly KnowledgeDocumentService $documents,
        private readonly KnowledgeBaseService $bases,
        private readonly VectorGateway $gateway
    ) {
    }

    /**
     * 确保连接器记录与默认映射规则存在
     */
    public function connector(): KnowledgeConnector
    {
        $connector = KnowledgeConnector::firstOrCreate(
            ['type' => self::TYPE_MDDOC],
            [
                'sync_frequency' => 0,
                'sync_time' => ConnectorSchedule::DEFAULT_TIME,
                'sync_interval_ms' => 0,
                'last_sync_status' => KnowledgeConnector::STATUS_NEVER,
                'last_sync_message' => '',
            ]
        );

        if (! KnowledgeConnectorRule::where('connector_id', $connector->id)->exists()) {
            foreach (self::DEFAULT_RULES as $index => $path) {
                KnowledgeConnectorRule::create([
                    'connector_id' => $connector->id,
                    'source_path' => $path,
                    'kb_id' => 0,
                    'sort' => $index + 1,
                ]);
            }
        }

        return $connector;
    }

    /**
     * 设置页右侧拓展卡片数据
     *
     * @return array<string,mixed>
     */
    public function panelData(): array
    {
        $connector = $this->connector();
        $rules = $this->rules($connector);
        $bases = $this->bases->options(false);

        $ruleRows = [];
        foreach ($rules as $rule) {
            $autoName = $this->autoKbName((string) $rule->source_path);
            $bound = (int) $rule->kb_id > 0 ? KnowledgeBase::find((int) $rule->kb_id) : null;

            $ruleRows[] = [
                'source_path' => (string) $rule->source_path,
                'kb_id' => (int) $rule->kb_id,
                'auto_kb_name' => $autoName,
                'kb_name' => $bound ? (string) $bound->name : $autoName,
            ];
        }

        return [
            'installed' => $this->adapter->installed(),
            'connector' => $this->connectorSummary($connector),
            'rules' => $ruleRows,
            'bases' => $bases,
            'frequency_options' => self::FREQUENCY_OPTIONS,
        ];
    }

    /**
     * @return \Illuminate\Support\Collection<int,KnowledgeConnectorRule>
     */
    protected function rules(KnowledgeConnector $connector)
    {
        return KnowledgeConnectorRule::where('connector_id', $connector->id)
            ->orderBy('sort')
            ->orderBy('id')
            ->get();
    }

    /**
     * 保存同步配置（同步频率、目标知识库映射）
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function saveConfig(array $data): array
    {
        $connector = $this->connector();

        $frequency = (int) ($data['sync_frequency'] ?? $connector->sync_frequency);
        if (! array_key_exists($frequency, self::FREQUENCY_OPTIONS)) {
            throw new \InvalidArgumentException('自动同步频率不正确');
        }

        $syncTimeInput = $data['sync_time'] ?? null;
        $syncTime = ($syncTimeInput === null || $syncTimeInput === '')
            ? (string) ($connector->sync_time ?: ConnectorSchedule::DEFAULT_TIME)
            : ConnectorSchedule::normalizeTime($syncTimeInput);

        $connector->sync_frequency = $frequency;
        $connector->sync_time = $syncTime;
        $connector->save();

        $rules = $data['rules'] ?? null;
        if (is_array($rules)) {
            $seen = [];
            $sort = 0;
            foreach ($rules as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $path = $this->normalizeSourcePath($row['source_path'] ?? '');
                if (isset($seen[$path])) {
                    continue;
                }
                $seen[$path] = true;

                $kbId = (int) ($row['kb_id'] ?? 0);
                if ($kbId > 0 && KnowledgeBase::find($kbId) === null) {
                    throw new \InvalidArgumentException('目标知识库不存在：' . $kbId);
                }

                $sort++;
                KnowledgeConnectorRule::updateOrCreate(
                    ['connector_id' => $connector->id, 'source_path' => $path],
                    ['kb_id' => $kbId, 'sort' => $sort]
                );
            }
        }

        return $this->panelData();
    }

    /**
     * 保存同步规则（当前为每篇文档同步间隔，用于降低向量模型请求频率）
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function saveSyncRules(array $data): array
    {
        $connector = $this->connector();

        $interval = $data['sync_interval_ms'] ?? $connector->sync_interval_ms;
        if (! is_numeric($interval) || (int) $interval < 0 || (int) $interval > 10000) {
            throw new \InvalidArgumentException('每篇同步间隔应为 0~10000 的整数（毫秒）');
        }

        $connector->sync_interval_ms = (int) $interval;
        $connector->save();

        return $this->connectorSummary($connector->fresh());
    }

    /**
     * 执行一批同步（每次处理 BATCH_SIZE 篇，前端循环调用直到 done=true）
     *
     * @return array{connector:array<string,mixed>,progress:array<string,mixed>}
     */
    public function runBatch(): array
    {
        if (! $this->adapter->installed()) {
            throw new \InvalidArgumentException('未安装或未启用「Markdown文档」应用，无法同步');
        }

        $lock = Cache::lock('cmspro.knowledge.mddoc.sync', 60);
        if (! $lock->get()) {
            throw new \InvalidArgumentException('同步任务正在执行，请稍后再试');
        }

        try {
            $connector = $this->connector();
            $stats = $this->normalizeStats($connector->last_stats);

            if ($connector->last_sync_status !== KnowledgeConnector::STATUS_RUNNING) {
                $stats = $this->blankStats();
                $connector->last_sync_status = KnowledgeConnector::STATUS_RUNNING;
                $connector->last_sync_message = '';
                $connector->last_stats = $stats;
                $connector->save();
            }

            try {
                $matched = $this->collectFiles($connector);
            } catch (\Throwable $e) {
                $connector->last_sync_status = KnowledgeConnector::STATUS_FAILED;
                $connector->last_sync_message = '扫描 Markdown 文档目录失败：' . mb_substr($e->getMessage(), 0, 400);
                $connector->last_stats = $stats;
                $connector->save();

                throw $e;
            }
            $total = count($matched);
            $stats['total'] = $total;
            $offset = min((int) ($stats['offset'] ?? 0), $total);

            $slice = array_slice($matched, $offset, self::BATCH_SIZE);
            $intervalMs = max(0, min(10000, (int) ($connector->sync_interval_ms ?? 0)));
            foreach ($slice as $item) {
                $processedBefore = (int) ($stats['created'] ?? 0) + (int) ($stats['updated'] ?? 0) + (int) ($stats['failed'] ?? 0);
                $this->syncOne($item['path'], $item['rule'], $stats);
                $processedAfter = (int) ($stats['created'] ?? 0) + (int) ($stats['updated'] ?? 0) + (int) ($stats['failed'] ?? 0);
                $offset++;

                // 仅对实际执行了索引/向量化的文档限速，跳过未变文档不等待
                if ($intervalMs > 0 && $processedAfter > $processedBefore) {
                    usleep($intervalMs * 1000);
                }
            }

            $stats['offset'] = $offset;
            $done = $offset >= $total;

            if ($done) {
                $stats['missing'] = $this->markMissing($matched);
                $hasFailed = (int) ($stats['failed'] ?? 0) > 0;
                $connector->last_sync_status = $hasFailed
                    ? KnowledgeConnector::STATUS_PARTIAL
                    : KnowledgeConnector::STATUS_SUCCESS;
                $connector->last_sync_message = $this->buildResultMessage($stats);
                $connector->last_sync_at = now();
            } else {
                $connector->last_sync_status = KnowledgeConnector::STATUS_RUNNING;
                $connector->last_sync_message = '正在同步 ' . $offset . ' / ' . $total;
            }

            $connector->last_stats = $stats;
            $connector->save();

            return [
                'connector' => $this->connectorSummary($connector->fresh()),
                'progress' => [
                    'done' => $done,
                    'offset' => $offset,
                    'total' => $total,
                    'percent' => $total > 0 ? (int) floor($offset / $total * 100) : ($done ? 100 : 0),
                    'stats' => $stats,
                ],
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * 定时任务入口：按配置频率触发，单次调度最多运行约 45 秒，未完成由下次调度续跑
     *
     * @param bool $force        任务管理手动执行/按周期调度时忽略「距上次同步是否满足频率」节流，但仍需自动同步频率大于 0
     * @param int  $maxSeconds   本次调用最长运行秒数
     */
    public function runScheduled(bool $force = false, int $maxSeconds = 45): void
    {
        if (! $this->adapter->installed()) {
            return;
        }

        $connector = $this->connector();
        $frequency = (int) $connector->sync_frequency;
        if ($frequency <= 0) {
            return;
        }

        if (! $force && ! ConnectorSchedule::isDue(
            $connector,
            $frequency,
            (string) ($connector->sync_time ?: ConnectorSchedule::DEFAULT_TIME)
        )) {
            return;
        }

        $deadline = microtime(true) + max(1, $maxSeconds);
        do {
            try {
                $result = $this->runBatch();
            } catch (\Throwable $e) {
                Log::warning('[cmspro.knowledge] 定时同步 Markdown 文档失败', ['error' => $e->getMessage()]);
                break;
            }

            if (! empty($result['progress']['done'])) {
                break;
            }
        } while (microtime(true) < $deadline);
    }

    /**
     * 汇总筛选可同步文件（按映射规则匹配，根目录 LICENSE 跳过）
     *
     * @return array<int,array{path:string,rule:KnowledgeConnectorRule}>
     */
    protected function collectFiles(KnowledgeConnector $connector): array
    {
        $rules = $this->rules($connector);
        $matched = [];

        foreach ($this->adapter->listMarkdownFiles() as $path) {
            $path = str_replace('\\', '/', trim($path));
            if ($path === '' || basename($path) === 'LICENSE.md') {
                continue;
            }

            $rule = $this->matchRule($path, $rules);
            if ($rule === null) {
                continue;
            }

            $matched[] = ['path' => $path, 'rule' => $rule];
        }

        usort($matched, static fn ($a, $b) => strcmp($a['path'], $b['path']));

        return $matched;
    }

    /**
     * 最长路径前缀优先匹配
     *
     * @param \Illuminate\Support\Collection<int,KnowledgeConnectorRule> $rules
     */
    protected function matchRule(string $path, $rules): ?KnowledgeConnectorRule
    {
        $matched = null;
        $matchedLength = -1;

        foreach ($rules as $rule) {
            $prefix = trim(str_replace('\\', '/', (string) $rule->source_path), '/');
            if ($prefix === '') {
                continue;
            }

            if ($path !== $prefix && ! str_starts_with($path, $prefix . '/')) {
                continue;
            }

            $length = mb_strlen($prefix);
            if ($length > $matchedLength) {
                $matched = $rule;
                $matchedLength = $length;
            }
        }

        return $matched;
    }

    /**
     * 同步单个文档
     *
     * @param array<string,mixed> $stats
     */
    protected function syncOne(string $path, KnowledgeConnectorRule $rule, array &$stats): void
    {
        $raw = $this->adapter->content($path);
        if ($raw === null) {
            $this->recordError($stats, '读取源文件失败：' . $path);
            return;
        }

        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }
        $content = trim(str_replace(["\r\n", "\r"], "\n", $raw));
        if ($content === '') {
            $this->recordError($stats, '源文件内容为空：' . $path);
            return;
        }

        $title = $this->adapter->title($path, $content);
        $contentHash = hash('sha256', $content);
        $documentKey = $this->documentKey($path);
        $base = $this->resolveRuleBase($rule);
        $doc = KnowledgeDocument::where('document_key', $documentKey)->first();

        if ($doc !== null) {
            $sameKb = (int) $doc->kb_id === (int) $base->id;
            $active = in_array((string) $doc->status, [
                KnowledgeDocument::STATUS_READY,
                KnowledgeDocument::STATUS_KEYWORD,
            ], true);

            if ($sameKb && $active && (string) $doc->content_hash === $contentHash && (string) $doc->title === $title) {
                $stats['skipped']++;
                return;
            }

            $oldKbId = (int) $doc->kb_id;
            if (! $sameKb) {
                $oldBase = KnowledgeBase::find($oldKbId);
                if ($oldBase !== null) {
                    $this->gateway->forgetDocument($oldBase->collection, (string) $doc->document_key, (int) $doc->id);
                }
            }

            $doc->kb_id = $base->id;
            $doc->title = $title;
            $doc->source_type = KnowledgeDocument::SOURCE_MDDOC;
            $doc->file_name = $path;
            $doc->content = $content;
            $doc->content_hash = $contentHash;
            $doc->char_count = mb_strlen($content);
            $doc->status = KnowledgeDocument::STATUS_PENDING;
            $doc->error_message = '';
            if (! $sameKb) {
                $doc->chunk_count = 0;
            }
            $doc->save();

            $doc = $this->documents->indexDocument($doc);
            $stats['updated']++;
            if ((string) $doc->status === KnowledgeDocument::STATUS_FAILED) {
                $this->recordError($stats, $path . '：' . (string) $doc->error_message);
            }
            if (! $sameKb) {
                $this->bases->refreshCounters($oldKbId);
            }
            return;
        }

        $doc = KnowledgeDocument::create([
            'kb_id' => $base->id,
            'title' => $title,
            'source_type' => KnowledgeDocument::SOURCE_MDDOC,
            'file_name' => $path,
            'content' => $content,
            'content_hash' => $contentHash,
            'document_key' => $documentKey,
            'status' => KnowledgeDocument::STATUS_PENDING,
            'chunk_count' => 0,
            'char_count' => mb_strlen($content),
            'error_message' => '',
        ]);

        $doc = $this->documents->indexDocument($doc);
        $stats['created']++;
        if ((string) $doc->status === KnowledgeDocument::STATUS_FAILED) {
            $this->recordError($stats, $path . '：' . (string) $doc->error_message);
        }
    }

    /**
     * 标记源文件已不存在的同步文档（不物理删除，恢复后重新同步即可恢复）
     *
     * @param array<int,array{path:string,rule:KnowledgeConnectorRule}> $matched
     */
    protected function markMissing(array $matched): int
    {
        $existingPaths = [];
        foreach ($matched as $item) {
            $existingPaths[(string) $item['path']] = true;
        }

        $missingCount = 0;
        $docs = KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_MDDOC)->get();

        foreach ($docs as $doc) {
            $path = (string) $doc->file_name;
            if ($path !== '' && isset($existingPaths[$path])) {
                continue;
            }

            $missingCount++;
            if ((string) $doc->status === KnowledgeDocument::STATUS_MISSING) {
                continue;
            }

            $oldKbId = (int) $doc->kb_id;
            $base = KnowledgeBase::find($oldKbId);
            if ($base !== null) {
                $this->gateway->forgetDocument($base->collection, (string) $doc->document_key, (int) $doc->id);
            }

            $doc->status = KnowledgeDocument::STATUS_MISSING;
            $doc->chunk_count = 0;
            $doc->error_message = '源文档不存在或已重命名，请检查 Markdown 文档';
            $doc->save();

            $this->bases->refreshCounters($oldKbId);
        }

        return $missingCount;
    }

    protected function resolveRuleBase(KnowledgeConnectorRule $rule): KnowledgeBase
    {
        if ((int) $rule->kb_id > 0) {
            $base = KnowledgeBase::find((int) $rule->kb_id);
            if ($base !== null) {
                return $base;
            }
        }

        $name = $this->autoKbName((string) $rule->source_path);
        $base = KnowledgeBase::where('name', $name)->orderBy('id')->first();
        if ($base !== null) {
            return $base;
        }

        return $this->bases->create([
            'name' => $name,
            'description' => '由 Markdown 文档同步自动创建',
            'status' => KnowledgeBase::STATUS_ENABLED,
        ]);
    }

    protected function autoKbName(string $sourcePath): string
    {
        $normalized = trim(str_replace('\\', '/', $sourcePath), '/');
        $name = basename($normalized);
        $name = $name !== '' ? $name . '知识库' : 'Markdown文档知识库';

        return mb_substr($name, 0, 100);
    }

    protected function documentKey(string $path): string
    {
        return 'mddoc_' . substr(hash('sha256', $path), 0, 40);
    }

    protected function normalizeSourcePath(mixed $value): string
    {
        $path = trim(str_replace('\\', '/', (string) $value), '/');
        if ($path === '' || str_contains($path, '..') || mb_strlen($path) > 255) {
            throw new \InvalidArgumentException('源目录路径不符合规范');
        }

        return $path;
    }

    /**
     * @return array<string,mixed>
     */
    protected function blankStats(): array
    {
        return [
            'offset' => 0,
            'total' => 0,
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'missing' => 0,
            'failed' => 0,
            'errors' => [],
        ];
    }

    /**
     * @param array<string,mixed>|null $stats
     * @return array<string,mixed>
     */
    protected function normalizeStats(?array $stats): array
    {
        $base = $this->blankStats();
        if (! is_array($stats)) {
            return $base;
        }

        foreach (['offset', 'total', 'created', 'updated', 'skipped', 'missing', 'failed'] as $key) {
            $base[$key] = max(0, (int) ($stats[$key] ?? 0));
        }
        $base['errors'] = is_array($stats['errors'] ?? null) ? array_values($stats['errors']) : [];

        return $base;
    }

    /**
     * @param array<string,mixed> $stats
     */
    protected function recordError(array &$stats, string $message): void
    {
        $stats['failed'] = (int) ($stats['failed'] ?? 0) + 1;
        $errors = is_array($stats['errors'] ?? null) ? $stats['errors'] : [];
        if (count($errors) < 3) {
            $errors[] = mb_substr($message, 0, 200);
        }
        $stats['errors'] = $errors;
    }

    /**
     * @param array<string,mixed> $stats
     */
    protected function buildResultMessage(array $stats): string
    {
        return '同步完成：新增 ' . (int) ($stats['created'] ?? 0)
            . '，更新 ' . (int) ($stats['updated'] ?? 0)
            . '，跳过 ' . (int) ($stats['skipped'] ?? 0)
            . '，源缺失 ' . (int) ($stats['missing'] ?? 0)
            . '，失败 ' . (int) ($stats['failed'] ?? 0);
    }

    /**
     * @return array<string,mixed>
     */
    protected function connectorSummary(KnowledgeConnector $connector): array
    {
        $stats = $this->normalizeStats($connector->last_stats);

        return [
            'sync_frequency' => (int) $connector->sync_frequency,
            'sync_time' => (string) ($connector->sync_time ?: ConnectorSchedule::DEFAULT_TIME),
            'sync_interval_ms' => (int) ($connector->sync_interval_ms ?? 0),
            'last_sync_at' => $connector->last_sync_at ? $connector->last_sync_at->format('Y-m-d H:i:s') : '',
            'last_sync_status' => (string) $connector->last_sync_status,
            'last_sync_status_label' => $connector->status_label,
            'last_sync_message' => (string) $connector->last_sync_message,
            'last_stats' => $stats,
        ];
    }
}