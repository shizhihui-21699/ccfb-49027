<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Enum\TankType;
use App\Domain\Exception\QuarantineCapacityException;
use App\Domain\Exception\SchedulingException;
use App\Domain\QuarantineRecord;
use App\Infrastructure\MarketRegistry;
use App\Support\Clock;

/**
 * 病死鱼隔离服务。
 *
 * 硬规则:死鱼要立刻隔离到检疫池,防止传染同池其他鱼。
 * 本方法同步完成"批次核销 + 检疫池容量校验 + 留痕",
 * 检疫池不够装时抛 QuarantineCapacityException,绝不允许静默丢鱼。
 */
final class MortalityService
{
    public function __construct(
        private readonly MarketRegistry $registry,
        private readonly Clock $clock,
    ) {
    }

    public function isolateDeadFish(string $batchId, int $deadCount, string $reason = '病死'): QuarantineRecord
    {
        $batch = $this->registry->batch($batchId);
        $fromTank = $this->registry->tank($batch->tankId);

        if ($fromTank->type === TankType::Quarantine) {
            throw new SchedulingException('检疫池内批次不再重复隔离');
        }

        $quarantine = $this->findQuarantineTank();
        $occupied = $this->registry->quarantineOccupancy($quarantine->id);
        if ($occupied + $deadCount > $quarantine->capacity) {
            throw new QuarantineCapacityException(sprintf(
                '检疫池 %s 容量不足:现有 %d 尾,新增死鱼 %d 尾,容量 %d 尾 —— 请立即人工增设检疫容器',
                $quarantine->name,
                $occupied,
                $deadCount,
                $quarantine->capacity,
            ));
        }

        [$deadHealthy, $deadWeak] = $batch->die($deadCount);

        // 死鱼作为尾数 0 之外的独立留痕进入检疫池台账(不占用活鱼批次体系)。
        $record = new QuarantineRecord(
            id: $this->registry->nextId('quar'),
            speciesCode: $batch->speciesCode,
            fromTankId: $fromTank->id,
            quarantineTankId: $quarantine->id,
            count: $deadCount,
            at: $this->clock->now(),
            reason: $reason,
        );
        $this->registry->addQuarantineRecord($record);

        return $record;
    }

    private function findQuarantineTank(): \App\Domain\Tank
    {
        foreach ($this->registry->allTanks() as $tank) {
            if ($tank->type === TankType::Quarantine) {
                return $tank;
            }
        }

        throw new SchedulingException('市场未配置检疫池,无法隔离死鱼');
    }
}
