<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Enum\TankType;
use App\Domain\Exception\TankFullException;

/**
 * 暂养池(主池 / 备用池 / 检疫池共用一个模型,以 type 区分)。
 *
 * 容量按"尾"计;当前占用尾数由 Registry 汇总批次得到,
 * Tank 自身只持有容量、温度与池类型。
 */
final class Tank
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly TankType $type,
        public readonly int $capacity,
        private float $temperatureC,
    ) {
        if ($capacity <= 0) {
            throw new \InvalidArgumentException('池容量必须为正数');
        }
    }

    public function temperatureC(): float
    {
        return $this->temperatureC;
    }

    public function setTemperatureC(float $temperatureC): void
    {
        $this->temperatureC = $temperatureC;
    }

    public function assertAccepts(int $occupiedCount, int $incomingCount): void
    {
        if ($occupiedCount + $incomingCount > $this->capacity) {
            throw new TankFullException(sprintf(
                '%s(%s)容量不足:当前 %d 尾,拟入 %d 尾,容量 %d 尾',
                $this->name,
                $this->id,
                $occupiedCount,
                $incomingCount,
                $this->capacity,
            ));
        }
    }

    public function isSameTemperatureWith(self $other, float $toleranceC): bool
    {
        return abs($this->temperatureC - $other->temperatureC) <= $toleranceC;
    }
}
