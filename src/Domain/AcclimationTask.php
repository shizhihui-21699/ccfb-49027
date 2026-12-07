<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Enum\AcclimationStatus;

/**
 * 备用池调温任务。
 *
 * 备用池水温必须提前调到与原池相近(容差内),鱼才能腾挪进来。
 * 调温速度 ratePerMinute 为摄氏度数/分钟,用于推算预计就绪时间(ETA)。
 */
final class AcclimationTask
{
    private AcclimationStatus $status = AcclimationStatus::Pending;

    public function __construct(
        public readonly string $id,
        public readonly string $tankId,
        public readonly float $targetTemperatureC,
        public readonly float $ratePerMinute,
        public readonly \DateTimeImmutable $createdAt,
    ) {
        if ($ratePerMinute <= 0) {
            throw new \InvalidArgumentException('调温速率必须为正数');
        }
    }

    public function status(): AcclimationStatus
    {
        return $this->status;
    }

    public function isReady(float $currentTemperatureC, float $toleranceC): bool
    {
        return abs($currentTemperatureC - $this->targetTemperatureC) <= $toleranceC;
    }

    public function markReady(): void
    {
        $this->status = AcclimationStatus::Ready;
    }

    public function cancel(): void
    {
        $this->status = AcclimationStatus::Cancelled;
    }

    /**
     * 预计还需多少分钟达到目标温度(按当前水温线性估算)。
     */
    public function estimatedRemainingMinutes(float $currentTemperatureC): int
    {
        if ($this->status !== AcclimationStatus::Pending) {
            return 0;
        }
        $gap = abs($this->targetTemperatureC - $currentTemperatureC);

        return (int) ceil($gap / $this->ratePerMinute);
    }
}
