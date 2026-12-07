<?php

declare(strict_types=1);

namespace App\Application\Dto;

/**
 * 腾挪建议(只读)。规划器只出建议,不执行;
 * 池长确认后转化为 RelocationOrder 交给 RelocationService 执行。
 */
final class RelocationProposal
{
    public function __construct(
        public readonly string $sourceTankId,
        public readonly string $backupTankId,
        public readonly int $tailsToMove,
        public readonly bool $temperatureReady,
        public readonly ?int $estimatedReadyInMinutes,
        public readonly string $reason,
    ) {
    }

    public function toArray(): array
    {
        return [
            'source_tank' => $this->sourceTankId,
            'backup_tank' => $this->backupTankId,
            'tails' => $this->tailsToMove,
            'temperature_ready' => $this->temperatureReady,
            'estimated_ready_in_minutes' => $this->estimatedReadyInMinutes,
            'reason' => $this->reason,
        ];
    }
}
