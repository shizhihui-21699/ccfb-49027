<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exception\SchedulingException;

/**
 * 鱼批次:同一次进货、同一鱼种、落在同一个池子里的一批鱼。
 *
 * 尾数一分为二:healthy(健壮)与 weak(体弱)。
 * 出货时体弱鱼优先出库,避免在池里耗死。
 */
final class FishBatch
{
    public function __construct(
        public readonly string $id,
        public readonly string $speciesCode,
        public readonly string $tankId,
        private int $healthyCount,
        private int $weakCount,
        public readonly \DateTimeImmutable $receivedAt,
    ) {
        if ($healthyCount < 0 || $weakCount < 0) {
            throw new \InvalidArgumentException('鱼批次尾数不能为负');
        }
    }

    public function healthyCount(): int
    {
        return $this->healthyCount;
    }

    public function weakCount(): int
    {
        return $this->weakCount;
    }

    public function totalCount(): int
    {
        return $this->healthyCount + $this->weakCount;
    }

    public function isExhausted(): bool
    {
        return $this->totalCount() === 0;
    }

    /**
     * 取出 n 尾,体弱鱼优先。
     * 返回 [取到的健壮尾数, 取到的体弱尾数]。
     */
    public function take(int $n): array
    {
        if ($n <= 0) {
            throw new \InvalidArgumentException('取出尾数必须为正数');
        }
        if ($n > $this->totalCount()) {
            throw new SchedulingException(sprintf(
                '批次 %s 存量不足:请求 %d 尾,实际 %d 尾',
                $this->id,
                $n,
                $this->totalCount(),
            ));
        }

        $takeWeak = min($n, $this->weakCount);
        $takeHealthy = $n - $takeWeak;
        $this->weakCount -= $takeWeak;
        $this->healthyCount -= $takeHealthy;

        return [$takeHealthy, $takeWeak];
    }

    /**
     * 病死 n 尾:同样先记体弱鱼(体弱者死亡率更高),不足部分记健壮鱼。
     * 返回 [病死健壮尾数, 病死体弱尾数]。
     */
    public function die(int $n): array
    {
        if ($n <= 0) {
            throw new \InvalidArgumentException('病死尾数必须为正数');
        }
        if ($n > $this->totalCount()) {
            throw new SchedulingException(sprintf(
                '批次 %s 病死数 %d 超过存量 %d',
                $this->id,
                $n,
                $this->totalCount(),
            ));
        }

        $dieWeak = min($n, $this->weakCount);
        $dieHealthy = $n - $dieWeak;
        $this->weakCount -= $dieWeak;
        $this->healthyCount -= $dieHealthy;

        return [$dieHealthy, $dieWeak];
    }

    /**
     * 拆出一个新批次用于腾挪(同鱼种)。当前批次扣减,新批次落到目标池。
     */
    public function splitForTank(string $newBatchId, string $targetTankId, int $n, \DateTimeImmutable $at): self
    {
        [$healthy, $weak] = $this->take($n);

        return new self($newBatchId, $this->speciesCode, $targetTankId, $healthy, $weak, $at);
    }
}
