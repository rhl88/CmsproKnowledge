<?php

namespace App\Apps\CmsproKnowledge\Services;

use App\Apps\CmsproKnowledge\Models\KnowledgeConnector;

/**
 * 连接器自动同步调度规则
 *
 * - 每 15 分钟 / 每小时：按间隔分钟判断（15 / 60）
 * - 每天：按 sync_time（HH:MM）判断，到达当天执行时间且当天尚未执行才触发
 */
class ConnectorSchedule
{
    public const DEFAULT_TIME = '00:00';

    /**
     * 自动同步频率（分钟）→ 任务管理 Cron 表达式
     *
     * @return string|null 仅手动同步返回 null
     */
    public static function cronFor(int $frequency, ?string $syncTime = null): ?string
    {
        if ($frequency === 15) {
            return '*/15 * * * *';
        }
        if ($frequency === 60) {
            return '0 * * * *';
        }
        if ($frequency === 1440) {
            [$hour, $minute] = self::splitTime($syncTime);

            return (int) $minute . ' ' . (int) $hour . ' * * *';
        }

        return null;
    }

    /**
     * 校验并规范化每天执行时间（HH:MM）
     */
    public static function normalizeTime($value): string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return self::DEFAULT_TIME;
        }

        if (! preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $value, $matches)) {
            throw new \InvalidArgumentException('每天同步执行时间格式不正确，应为 HH:MM');
        }

        return sprintf('%02d:%02d', (int) $matches[1], (int) $matches[2]);
    }

    /**
     * 定时调度是否已到执行时机（不含 running 断点续跑，由调用方判断 running 直接续跑）
     */
    public static function isDue(KnowledgeConnector $connector, int $frequency, ?string $syncTime = null): bool
    {
        if ($frequency <= 0) {
            return false;
        }

        if ($connector->last_sync_status === KnowledgeConnector::STATUS_RUNNING) {
            return true;
        }

        if ($frequency === 1440) {
            [$hour, $minute] = self::splitTime($syncTime);
            $todayScheduled = now()->copy()->setTime((int) $hour, (int) $minute, 0);

            // 今天执行时间还没到，不触发
            if (now()->lt($todayScheduled)) {
                return false;
            }

            // 今天执行时间已过：只有今天尚未执行过才触发
            return $connector->last_sync_at === null
                || $connector->last_sync_at->lt($todayScheduled);
        }

        if ($connector->last_sync_at === null) {
            return true;
        }

        return $connector->last_sync_at->diffInMinutes(now()) >= $frequency;
    }

    /**
     * @return array{0:string,1:string} [hour, minute]
     */
    protected static function splitTime(?string $syncTime): array
    {
        $normalized = self::normalizeTime($syncTime ?? self::DEFAULT_TIME);
        [$hour, $minute] = explode(':', $normalized);

        return [$hour, $minute];
    }
}