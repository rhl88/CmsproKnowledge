<?php

namespace App\Apps\CmsproKnowledge\Tests;

use App\Apps\CmsproKnowledge\Services\VectorGateway;

/**
 * 测试用向量网关：不触达 AI 基座真实服务，记录调用参数便于断言
 */
class FakeVectorGateway extends VectorGateway
{
    public bool $available = true;

    public string $reason = '';

    public bool $failIngest = false;

    public string $failIngestMessage = '向量模型调用失败：模拟异常';

    public int $chunksToReturn = 2;

    public array $ingested = [];

    public array $searches = [];

    public array $forgottenDocuments = [];

    public array $forgottenCollections = [];

    /** @var array<string,array<int,array<string,mixed>>> */
    public array $resultsByCollection = [];

    public function available(): bool
    {
        return $this->available;
    }

    public function unavailableReason(): string
    {
        return $this->reason;
    }

    public function ingest(string $content, array $options): int
    {
        if ($this->failIngest) {
            throw new \RuntimeException($this->failIngestMessage);
        }

        $this->ingested[] = ['content' => $content, 'options' => $options];

        return $this->chunksToReturn;
    }

    public function search(string $query, array $options): array
    {
        $this->searches[] = ['query' => $query, 'options' => $options];

        $collection = (string) ($options['collection'] ?? '');

        return $this->resultsByCollection[$collection] ?? [];
    }

    public function buildContext(array $items, int $maxChars = 6000): string
    {
        $lines = [];
        foreach ($items as $i => $item) {
            $lines[] = '[片段' . ($i + 1) . '] ' . ($item['title'] ?? '') . "\n" . ($item['content'] ?? '');
        }

        return mb_substr(implode("\n\n", $lines), 0, $maxChars);
    }

    public function forgetDocument(string $collection, string $documentKey, int $documentId): void
    {
        $this->forgottenDocuments[] = [
            'collection' => $collection,
            'document_key' => $documentKey,
            'document_id' => $documentId,
        ];
    }

    public function forgetCollection(string $collection): void
    {
        $this->forgottenCollections[] = $collection;
    }
}