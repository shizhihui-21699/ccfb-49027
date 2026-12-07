<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\AcclimationTask;
use App\Domain\Enum\AcclimationStatus;
use App\Domain\Enum\TankType;
use App\Domain\Exception\SchedulingException;
use App\Infrastructure\MarketRegistry;
use App\Support\Clock;

/**
 * 备用池调温服务。
 *
 * 规则:备用池水温得提前调到和原池相近。这里负责
 *  - 依据原池水温下达调温任务;
 *  - 随模拟时钟推进更新备用池水温;
 *  - 达到目标(含容差)后把任务置为 Ready,腾挪服务才放行。
 */
final class AcclimationService
{
    public function __construct(
        private readonly MarketRegistry $registry,
        private readonly Clock $clock,
        private readonly float $temperatureToleranceC = 1.0,
    ) {
    }

    public function toleranceC(): float
    {
        return $this->temperatureToleranceC;
    }

    /**
     * 为备用池下达调温任务,目标温度对齐原池当前水温。
     */
    public function startAcclimation(
        string $backupTankId,
        string $sourceTankId,
        float $ratePerMinute = 0.2,
    ): AcclimationTask {
        $backup = $this->registry->tank($backupTankId);
        $source = $this->registry->tank($sourceTankId);

        if ($backup->type !== TankType::Backup) {
            throw new SchedulingException(sprintf('%s 不是备用池,不能下达调温任务', $backup->name));
        }

        // 同一备用池已有进行中的调温任务,先取消,避免两个任务同时驱动水温。
        $existing = $this->registry->latestPendingAcclimation($backupTankId);
        $existing?->cancel();

        $task = new AcclimationTask(
            id: $this->registry->nextId('accl'),
            tankId: $backupTankId,
            targetTemperatureC: $source->temperatureC(),
            ratePerMinute: $ratePerMinute,
            createdAt: $this->clock->now(),
        );
        $this->registry->saveAcclimationTask($task);

        return $task;
    }

    /**
     * 时钟推进后调用:让每个进行中的调温任务驱动备用池水温朝目标移动。
     * 到达容差范围内即标记 Ready。
     */
    public function tick(int $elapsedMinutes): void
    {
        foreach ($this->registry->allTanks() as $tank) {
            if ($tank->type !== TankType::Backup) {
                continue;
            }
            $task = $this->registry->latestPendingAcclimation($tank->id);
            if ($task === null) {
                continue;
            }

            $current = $tank->temperatureC();
            $target = $task->targetTemperatureC;
            if (abs($target - $current) <= $this->temperatureToleranceC) {
                $tank->setTemperatureC($target);
                $task->markReady();
                continue;
            }

            $movement = $task->ratePerMinute * $elapsedMinutes;
            $next = $current < $target
                ? min($target, $current + $movement)
                : max($target, $current - $movement);
            $tank->setTemperatureC($next);

            if ($task->isReady($next, $this->temperatureToleranceC)) {
                $task->markReady();
            }
        }
    }

    public function isTankReadyFor(string $backupTankId, string $sourceTankId): bool
    {
        $backup = $this->registry->tank($backupTankId);
        $source = $this->registry->tank($sourceTankId);

        return $backup->isSameTemperatureWith($source, $this->temperatureToleranceC);
    }
}
