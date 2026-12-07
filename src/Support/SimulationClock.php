<?php

declare(strict_types=1);

namespace App\Support;

/**
 * 演示与测试用的可拨动时钟:服务本身只依赖 Clock 接口,
 * 生产环境替换成 SystemClock 即可。
 */
final class SimulationClock implements Clock
{
    private \DateTimeImmutable $current;

    public function __construct(\DateTimeImmutable $startAt)
    {
        $this->current = $startAt;
    }

    public function now(): \DateTimeImmutable
    {
        return $this->current;
    }

    public function advance(int $minutes): void
    {
        $this->current = $this->current->modify(sprintf('+%d minutes', $minutes));
    }
}
