<?php

namespace App\Apps\CmsproKnowledge\Services;

use App\Apps\CmsproKnowledge\Models\KnowledgeBase;
use App\Apps\CmsproKnowledge\Models\KnowledgeConnector;
use App\Apps\CmsproKnowledge\Models\KnowledgeConnectorRule;
use App\Apps\CmsproKnowledge\Models\KnowledgeDocument;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 站点内容连接器同步服务
 *
 * 职责：
 * 1. 维护内容连接器配置（同步频率）与内容分类映射规则（默认全部内容 + 各顶层内容分类）
 * 2. 只读取内容管理（contents）中「已发布」的内容，按分类树映射到顶层分类对应的知识库
 * 3. 按内容摘要增量同步：新增/更新/跳过不变内容；内容下线、删除或改为草稿时标记「源缺失」而不物理删除
 * 4. 分批处理（默认每批 25 篇），支持设置页「立即同步」连续调用与定时任务断点续跑
 */
class ContentSyncService
{
    public const TYPE_CONTENT = KnowledgeConnector::TYPE_CONTENT;

    public const BATCH_SIZE = 25;

    public const RULE_ALL = '*';

    public const RULE_CATEGORY_PREFIX = 'category:';

    public const FREQUENCY_OPTIONS = [
        0 => '仅手动同步',
        15 => '每 15 分钟',
        60 => '每小时',
        1440 => '每天',
    ];

    public function __construct(
        private readonly ContentSourceAdapter $adapter,
        private readonly KnowledgeDocumentService $documents,
        private readonly KnowledgeBaseService $bases,
        private readonly VectorGateway $gateway
    ) {
    }

    /**
     * 确保连接器记录与默认映射规则存在（全部内容 + 当前全部内容分类）
     */
    public function connector(): KnowledgeConnector
    {
        $connector = KnowledgeConnector::firstOrCreate(
            ['type' => self::TYPE_CONTENT],
            [
                'sync_frequency' => 0,
                'sync_time' => ConnectorSchedule::DEFAULT_TIME,
                'sync_interval_ms' => 0,
                'last_sync_status' => KnowledgeConnector::STATUS_NEVER,
                'last_sync_message' => '',
            ]
        );

        $this->ensureRules($connector);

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
        $rules = $this->rules($connector)->keyBy('source_path');
        $bases = $this->bases->options(false);
        $categories = $this->adapter->topLevelCategories();

        $ruleRows = [];
        $defaultRule = $rules->get(self::RULE_ALL);
        $ruleRows[] = $this->buildRuleRow(
            self::RULE_ALL,
            '全部内容（默认）',
            '站点内容知识库',
            $defaultRule ? (int) $defaultRule->kb_id : 0
        );

        foreach ($categories as $category) {
            $key = self::RULE_CATEGORY_PREFIX . $category['id'];
            $rule = $rules->get($key);
            $ruleRows[] = $this->buildRuleRow(
                $key,
                $category['path'],
                mb_substr($category['name'] . '内容知识库', 0, 100),
                $rule ? (int) $rule->kb_id : 0
            );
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
     * 保存同步配置（同步频率、内容分类到知识库的映射）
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

        $normalizedRules = [];
        $rules = $data['rules'] ?? null;
        if (is_array($rules)) {
            $categoryIds = [];
            foreach ($this->adapter->categories() as $category) {
                $categoryIds[(int) $category['id']] = true;
            }

            $seen = [];
            foreach ($rules as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $path = trim((string) ($row['source_path'] ?? ''));
                if ($path !== self::RULE_ALL) {
                    if (! str_starts_with($path, self::RULE_CATEGORY_PREFIX)) {
                        throw new \InvalidArgumentException('映射规则来源不符合规范');
                    }
                    $categoryId = (int) substr($path, strlen(self::RULE_CATEGORY_PREFIX));
                    if ($categoryId <= 0 || ! isset($categoryIds[$categoryId])) {
                        throw new \InvalidArgumentException('内容分类不存在：' . $categoryId);
                    }
                }

                if (isset($seen[$path])) {
                    continue;
                }
                $seen[$path] = true;

                $kbId = (int) ($row['kb_id'] ?? 0);
                if ($kbId > 0 && KnowledgeBase::find($kbId) === null) {
                    throw new \InvalidArgumentException('目标知识库不存在：' . $kbId);
                }

                $normalizedRules[] = ['source_path' => $path, 'kb_id' => $kbId];
            }
        }

        DB::transaction(function () use ($connector, $frequency, $syncTime, $normalizedRules): void {
            $connector->sync_frequency = $frequency;
            $connector->sync_time = $syncTime;
            $connector->save();

            $sort = 0;
            foreach ($normalizedRules as $row) {
                $sort++;
                KnowledgeConnectorRule::updateOrCreate(
                    ['connector_id' => $connector->id, 'source_path' => $row['source_path']],
                    ['kb_id' => $row['kb_id'], 'sort' => $sort]
                );
            }
        });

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
            throw new \InvalidArgumentException('未检测到可用的内容管理数据，无法同步');
        }

        $lock = Cache::lock('cmspro.knowledge.content.sync', 60);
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
                $matched = $this->collectItems($connector);
            } catch (\Throwable $e) {
                $connector->last_sync_status = KnowledgeConnector::STATUS_FAILED;
                $connector->last_sync_message = '扫描内容管理数据失败：' . mb_substr($e->getMessage(), 0, 400);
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
                $this->syncOne($item, $stats);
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
                Log::warning('[cmspro.knowledge] 定时同步站点内容失败', ['error' => $e->getMessage()]);
                break;
            }

            if (! empty($result['progress']['done'])) {
                break;
            }
        } while (microtime(true) < $deadline);
    }

    /**
     * 确保默认映射规则存在：全部内容默认规则 + 每个内容分类一条规则
     */
    protected function ensureRules(KnowledgeConnector $connector): void
    {
        $sort = 0;
        KnowledgeConnectorRule::firstOrCreate(
            ['connector_id' => $connector->id, 'source_path' => self::RULE_ALL],
            ['kb_id' => 0, 'sort' => ++$sort]
        );

        foreach ($this->adapter->topLevelCategories() as $category) {
            $sort++;
            KnowledgeConnectorRule::firstOrCreate(
                ['connector_id' => $connector->id, 'source_path' => self::RULE_CATEGORY_PREFIX . $category['id']],
                ['kb_id' => 0, 'sort' => $sort]
            );
        }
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
     * 汇总可同步内容（仅已发布内容，轻量字段）
     *
     * @return array<int,array<string,mixed>>
     */
    protected function collectItems(KnowledgeConnector $connector): array
    {
        $categories = $this->adapter->categories();
        $categoryMap = [];
        foreach ($categories as $category) {
            $categoryMap[(int) $category['id']] = $category;
        }

        $rules = $this->rules($connector)->keyBy('source_path');
        $items = [];

        foreach ($this->adapter->publishedContents() as $row) {
            $categoryId = (int) $row['category_id'];
            $category = $categoryMap[$categoryId] ?? null;
            $rule = $this->matchRule($categoryId, $rules, $categoryMap);
            if ($rule === null) {
                continue;
            }

            $ruleCategoryName = '';
            if (str_starts_with((string) $rule->source_path, self::RULE_CATEGORY_PREFIX)) {
                $ruleCategoryId = (int) substr((string) $rule->source_path, strlen(self::RULE_CATEGORY_PREFIX));
                $ruleCategoryName = (string) ($categoryMap[$ruleCategoryId]['name'] ?? '');
            }

            $items[] = [
                'id' => (int) $row['id'],
                'rule' => $rule,
                'category_path' => $category['path'] ?? '未分类',
                'rule_category_name' => $ruleCategoryName,
            ];
        }

        usort($items, static fn ($a, $b) => $a['id'] <=> $b['id']);

        return $items;
    }

    /**
     * 按内容分类向上查找映射规则：先精确分类，再逐级父分类，最后回落到「全部内容」
     *
     * @param \Illuminate\Support\Collection<string,KnowledgeConnectorRule> $rules
     * @param array<int,array<string,mixed>> $categoryMap
     */
    protected function matchRule(int $categoryId, $rules, array $categoryMap): ?KnowledgeConnectorRule
    {
        $currentId = $categoryId;
        $guard = 0;
        while ($currentId > 0 && isset($categoryMap[$currentId]) && $guard < 20) {
            $key = self::RULE_CATEGORY_PREFIX . $currentId;
            if ($rules->has($key)) {
                return $rules->get($key);
            }
            $currentId = (int) ($categoryMap[$currentId]['parent_id'] ?? 0);
            $guard++;
        }

        return $rules->get(self::RULE_ALL);
    }

    /**
     * 同步单篇已发布内容
     *
     * @param array<string,mixed> $item
     * @param array<string,mixed> $stats
     */
    protected function syncOne(array $item, array &$stats): void
    {
        $id = (int) $item['id'];
        $row = $this->adapter->findPublishedContent($id);
        if ($row === null) {
            $this->recordError($stats, '内容不存在或未发布：#' . $id);
            return;
        }

        $title = trim((string) $row->title);
        if ($title === '') {
            $title = '未命名内容 #' . $id;
        }
        $title = mb_substr($title, 0, 200);

        $content = $this->buildContentText($row);
        if ($content === '') {
            $this->recordError($stats, '内容正文与摘要均为空：' . $title);
            return;
        }

        $categoryPath = (string) ($item['category_path'] ?? '未分类');
        $fileName = mb_substr('内容管理 / ' . $categoryPath . ' / ' . $title, 0, 255);
        $contentHash = hash('sha256', $content);
        $documentKey = $this->documentKey($id);
        $rule = $item['rule'];
        $base = $this->resolveRuleBase($rule, (string) ($item['rule_category_name'] ?? ''));
        $doc = KnowledgeDocument::where('document_key', $documentKey)->first();

        if ($doc !== null) {
            $sameKb = (int) $doc->kb_id === (int) $base->id;
            $active = in_array((string) $doc->status, [
                KnowledgeDocument::STATUS_READY,
                KnowledgeDocument::STATUS_KEYWORD,
            ], true);

            if ($sameKb && $active
                && (string) $doc->content_hash === $contentHash
                && (string) $doc->title === $title
                && (string) $doc->file_name === $fileName) {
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
            $doc->source_type = KnowledgeDocument::SOURCE_CONTENT;
            $doc->file_name = $fileName;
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
                $this->recordError($stats, $title . '：' . (string) $doc->error_message);
            }
            if (! $sameKb) {
                $this->bases->refreshCounters($oldKbId);
            }
            return;
        }

        $doc = KnowledgeDocument::create([
            'kb_id' => $base->id,
            'title' => $title,
            'source_type' => KnowledgeDocument::SOURCE_CONTENT,
            'file_name' => $fileName,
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
            $this->recordError($stats, $title . '：' . (string) $doc->error_message);
        }
    }

    /**
     * 将内容管理的标题、摘要、正文、关键词整理为知识库正文（HTML 转为纯文本）
     *
     * @return string
     */
    protected function buildContentText(object $row): string
    {
        $summary = trim((string) ($row->summary ?? ''));
        $body = $this->plainText((string) ($row->content ?? ''));
        $keywords = trim((string) ($row->keywords ?? ''));

        $parts = [];
        if ($summary !== '') {
            $parts[] = $summary;
        }
        if ($body !== '' && $body !== $summary) {
            $parts[] = $body;
        }
        if ($parts === []) {
            return '';
        }
        if ($keywords !== '') {
            $parts[] = '关键词：' . $keywords;
        }

        return trim(implode("\n\n", $parts));
    }

    /**
     * HTML 正文转纯文本，保留基本段落换行
     */
    protected function plainText(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $text = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', '', $html) ?? $html;
        $text = preg_replace('/<br\s*\/?>/i', "\n", $text) ?? $text;
        $text = preg_replace('/<\/(p|div|li|h[1-6]|tr|section|article|blockquote)>/i', "\n", $text) ?? $text;
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\r\n", "\r", "\xC2\xA0"], ["\n", "\n", ' '], $text);
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * 标记来源内容不存在、已下线或不再发布的同步文档（不物理删除，恢复发布后重新同步即可恢复）
     *
     * @param array<int,array<string,mixed>> $matched
     */
    protected function markMissing(array $matched): int
    {
        $existingKeys = [];
        foreach ($matched as $item) {
            $existingKeys[$this->documentKey((int) $item['id'])] = true;
        }

        $missingCount = 0;
        $docs = KnowledgeDocument::where('source_type', KnowledgeDocument::SOURCE_CONTENT)->get();

        foreach ($docs as $doc) {
            $key = (string) $doc->document_key;
            if ($key === '' || isset($existingKeys[$key])) {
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
            $doc->error_message = '源内容不存在、已下线或未发布，请检查内容管理';
            $doc->save();

            $this->bases->refreshCounters($oldKbId);
        }

        return $missingCount;
    }

    protected function resolveRuleBase(KnowledgeConnectorRule $rule, string $ruleCategoryName): KnowledgeBase
    {
        if ((int) $rule->kb_id > 0) {
            $base = KnowledgeBase::find((int) $rule->kb_id);
            if ($base !== null) {
                return $base;
            }
        }

        $name = $this->autoKbName((string) $rule->source_path, $ruleCategoryName);
        $base = KnowledgeBase::where('name', $name)->orderBy('id')->first();
        if ($base !== null) {
            return $base;
        }

        return $this->bases->create([
            'name' => $name,
            'description' => '由内容管理同步自动创建',
            'status' => KnowledgeBase::STATUS_ENABLED,
        ]);
    }

    protected function autoKbName(string $sourcePath, string $ruleCategoryName = ''): string
    {
        if ($sourcePath === self::RULE_ALL) {
            return '站点内容知识库';
        }

        $name = trim($ruleCategoryName);
        $name = $name !== '' ? $name . '内容知识库' : '站点内容知识库';

        return mb_substr($name, 0, 100);
    }

    protected function documentKey(int $id): string
    {
        return 'content_' . $id;
    }

    /**
     * @return array<string,mixed>
     */
    protected function buildRuleRow(string $sourcePath, string $label, string $autoKbName, int $kbId): array
    {
        $bound = $kbId > 0 ? KnowledgeBase::find($kbId) : null;

        return [
            'source_path' => $sourcePath,
            'label' => $label,
            'kb_id' => $kbId,
            'auto_kb_name' => $autoKbName,
            'kb_name' => $bound ? (string) $bound->name : $autoKbName,
        ];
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