<?php

namespace App\Apps\CmsproKnowledge\Services;

use App\Apps\CmsproAibase\Support\Ai;
use Illuminate\Support\Facades\Log;

/**
 * 知识库对话测试服务（后台「对话测试」Tab）
 *
 * 用 AI 基座语言模型真实走一遍知识库问答链路，验证对接后的实际效果：
 * - prefetch：知识库预检索，把命中上下文拼入系统提示词后对话
 * - tools：把知识库检索注册为 Function Calling 工具，由模型按需调用；失败或无文本时回退预检索
 * - off：关闭知识库，走普通 AI 对话，便于对比
 *
 * AI 基座未安装、未启用或没有可用语言模型时抛出异常，由控制器返回友好提示。
 */
class KnowledgeChatService
{
    public const CONSUMER = 'cmspro.knowledge';

    public const MODE_PREFETCH = 'prefetch';

    public const MODE_TOOLS = 'tools';

    public const MODE_OFF = 'off';

    private const DEFAULT_SYSTEM_PROMPT = '你是 AI 知识库问答测试助手，请准确、简洁地回答用户问题；涉及知识库资料时请说明依据，资料没有覆盖的内容请如实告知，不要编造。';

    private const TOOL_PROMPT = '你可以调用 knowledge_search 工具检索 AI 知识库中的资料。当用户问题涉及产品说明、业务政策、常见问题或内部资料时，请先调用工具；若返回的资料与问题相关，请优先依据资料回答；资料没有覆盖时请如实说明，不要编造。';

    public function __construct(
        private readonly KnowledgeSearchService $searchService,
        private readonly KnowledgeToolService $toolService
    ) {
    }

    /**
     * AI 基座语言模型是否可用
     */
    public function aiAvailable(): bool
    {
        if (! class_exists(Ai::class)) {
            return false;
        }

        try {
            return Ai::installed() && Ai::available('language');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * AI 基座语言模型不可用原因
     */
    public function aiUnavailableReason(): string
    {
        if (! class_exists(Ai::class)) {
            return '未安装「AI基座」应用，请先安装并启用 AI 基座，再配置可用的语言模型。';
        }

        if (! Ai::installed()) {
            return '未安装或未启用「AI基座」应用，请在应用管理中安装并启用 AI 基座。';
        }

        try {
            $reason = trim((string) Ai::reason());

            return $reason !== '' ? $reason : 'AI 基座尚未配置可用的语言模型，请在「AI基座 - 模型管理」中添加并启用语言模型。';
        } catch (\Throwable) {
            return 'AI 基座暂不可用，请检查 AI 基座应用状态与语言模型配置。';
        }
    }

    /**
     * 执行一次对话测试
     *
     * @param array<int,int|string> $kbIds
     * @param array<int,array{role:string,content:string}> $history 历史消息（仅 user / assistant）
     * @return array<string,mixed>
     */
    public function chat(string $question, array $kbIds = [], string $mode = self::MODE_PREFETCH, array $history = [], string $systemPrompt = '', string $model = ''): array
    {
        $question = trim($question);
        if ($question === '') {
            throw new \InvalidArgumentException('请输入要测试的问题');
        }

        if (! $this->aiAvailable()) {
            throw new \RuntimeException($this->aiUnavailableReason());
        }

        if (! in_array($mode, [self::MODE_PREFETCH, self::MODE_TOOLS, self::MODE_OFF], true)) {
            $mode = self::MODE_PREFETCH;
        }

        $started = microtime(true);
        $system = trim($systemPrompt) !== '' ? trim($systemPrompt) : self::DEFAULT_SYSTEM_PROMPT;
        $messages = $this->buildMessages($history, $question);

        $options = ['max_tokens' => 800];
        if (trim($model) !== '') {
            $options['model'] = trim($model);
        }

        $notice = '';
        $knowledge = $this->emptyKnowledge();
        $answer = '';

        if ($mode === self::MODE_OFF) {
            $options['system'] = $system;
            $result = Ai::for(self::CONSUMER, 'chat_test')->chat($messages, $options);
            $answer = trim((string) $result->text);
        } elseif ($mode === self::MODE_TOOLS) {
            try {
                [$answer, $knowledge] = $this->chatWithTools($messages, $system, $options, $kbIds);
                if ($answer === '') {
                    throw new \RuntimeException('模型未返回有效文本');
                }
            } catch (\Throwable $e) {
                Log::warning('[cmspro.knowledge] 对话测试工具调用失败，回退预检索', ['error' => $e->getMessage()]);
                $notice = '工具调用失败，已回退为预检索：' . $e->getMessage();
                [$answer, $knowledge] = $this->chatWithPrefetch($messages, $system, $options, $kbIds);
            }
        } else {
            [$answer, $knowledge] = $this->chatWithPrefetch($messages, $system, $options, $kbIds);
        }

        if ($answer === '') {
            throw new \RuntimeException('AI 未返回有效回复，请检查模型配置或稍后重试');
        }

        return [
            'answer' => $answer,
            'mode' => $mode,
            'knowledge' => $knowledge,
            'notice' => $notice,
            'took_ms' => (int) round((microtime(true) - $started) * 1000),
        ];
    }

    /**
     * 预检索模式
     *
     * @param array<int,array{role:string,content:string}> $messages
     * @param array<string,mixed> $options
     * @param array<int,int|string> $kbIds
     * @return array{0:string,1:array<string,mixed>}
     */
    protected function chatWithPrefetch(array $messages, string $system, array $options, array $kbIds): array
    {
        $knowledge = $this->emptyKnowledge();
        $systemWithKnowledge = $system;

        try {
            $lastMessage = end($messages);
            $query = is_array($lastMessage) ? (string) ($lastMessage['content'] ?? '') : '';
            $result = $this->searchService->search($query, $kbIds, [
                'limit' => max(1, min(20, (int) cmspro_knowledge_setting('default_limit', 5))),
                'mode' => KnowledgeSearchService::MODE_AUTO,
            ]);
            $knowledge = $this->formatKnowledge($result);
            if ((int) $result['count'] > 0 && trim((string) $result['context']) !== '') {
                $instruction = "以下是从知识库检索到的参考资料，请优先依据资料回答用户问题；资料没有覆盖的内容请如实说明，不要编造。\n\n" . $result['context'];
                $systemWithKnowledge = trim($system) . "\n\n" . $instruction;
            }
        } catch (\Throwable $e) {
            $knowledge['error'] = $e->getMessage();
        }

        $options['system'] = $systemWithKnowledge;
        $aiResult = Ai::for(self::CONSUMER, 'chat_test')->chat($messages, $options);

        return [trim((string) $aiResult->text), $knowledge];
    }

    /**
     * 工具调用模式（Function Calling：knowledge_search）
     *
     * @param array<int,array{role:string,content:string}> $messages
     * @param array<string,mixed> $options
     * @param array<int,int|string> $kbIds
     * @return array{0:string,1:array<string,mixed>}
     */
    protected function chatWithTools(array $messages, string $system, array $options, array $kbIds): array
    {
        $toolResults = [];
        $executor = function (string $name, array $arguments) use (&$toolResults, $kbIds): array {
            if ($kbIds !== []) {
                // 后台已选择知识库范围时，强制使用所选范围，避免模型越界检索
                $arguments['kb_ids'] = array_values($kbIds);
            }
            $result = $this->toolService->run($name, $arguments);
            $toolResults[] = ['name' => $name, 'arguments' => $arguments, 'result' => $result];

            return $result;
        };

        $options['system'] = trim($system) . "\n\n" . self::TOOL_PROMPT;
        $aiResult = Ai::for(self::CONSUMER, 'chat_test')->tools($messages, [$this->toolService->definition()], $executor, $options);

        $knowledge = $this->emptyKnowledge();
        if ($toolResults !== []) {
            $last = $toolResults[count($toolResults) - 1]['result'];
            $knowledge = [
                'used' => (int) ($last['count'] ?? 0) > 0,
                'retrieval_mode' => (string) ($last['mode'] ?? ''),
                'fallback_reason' => (string) ($last['fallback_reason'] ?? ''),
                'count' => (int) ($last['count'] ?? 0),
                'items' => is_array($last['items'] ?? null) ? $last['items'] : [],
                'context' => (string) ($last['context'] ?? ''),
                'calls' => array_map(static function (array $item): array {
                    return [
                        'name' => (string) $item['name'],
                        'query' => (string) ($item['arguments']['query'] ?? ''),
                        'count' => (int) ($item['result']['count'] ?? 0),
                        'mode' => (string) ($item['result']['mode'] ?? ''),
                    ];
                }, $toolResults),
            ];
        }

        return [trim((string) $aiResult->text), $knowledge];
    }

    /**
     * @param array<int,array{role:string,content:string}> $history
     * @return array<int,array{role:string,content:string}>
     */
    protected function buildMessages(array $history, string $question): array
    {
        $messages = [];
        foreach (array_slice($history, -12) as $item) {
            $role = (string) ($item['role'] ?? '');
            $content = trim((string) ($item['content'] ?? ''));
            if (! in_array($role, ['user', 'assistant'], true) || $content === '') {
                continue;
            }
            $messages[] = ['role' => $role, 'content' => mb_substr($content, 0, 4000)];
        }
        $messages[] = ['role' => 'user', 'content' => $question];

        return $messages;
    }

    /**
     * @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    protected function formatKnowledge(array $result): array
    {
        $items = [];
        foreach (($result['items'] ?? []) as $item) {
            $items[] = [
                'title' => (string) ($item['title'] ?? ''),
                'content' => (string) ($item['content'] ?? ''),
                'score' => (float) ($item['score'] ?? 0),
                'kb_name' => (string) ($item['kb_name'] ?? ''),
                'document_id' => (int) ($item['document_id'] ?? 0),
                'match_type' => (string) ($item['match_type'] ?? ''),
            ];
        }

        return [
            'used' => count($items) > 0,
            'retrieval_mode' => (string) ($result['mode'] ?? 'none'),
            'fallback_reason' => (string) ($result['fallback_reason'] ?? ''),
            'count' => count($items),
            'items' => $items,
            'context' => (string) ($result['context'] ?? ''),
            'calls' => [],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    protected function emptyKnowledge(): array
    {
        return [
            'used' => false,
            'retrieval_mode' => 'none',
            'fallback_reason' => '',
            'count' => 0,
            'items' => [],
            'context' => '',
            'calls' => [],
        ];
    }
}