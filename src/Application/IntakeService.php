<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\Dto\RelocationProposal;
use App\Domain\Enum\TankType;
use App\Domain\FishBatch;
use App\Infrastructure\MarketRegistry;
use App\Support\Clock;

/**
 * 进货入池服务。
 *
 * 主暂养池按剩余容量依次容纳;主池全部放不下时,未安置部分不允许硬塞,
 * 而是返回腾挪建议(由池长决定腾挪顺序后再二次入池)。
 */
final class IntakeService
{
    public function __construct(
        private readonly MarketRegistry $registry,
        private readonly RelocationPlanner $planner,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @return array{
     *   placed: array<int, array{tank:string, batch_id:string, tails:int}>,
     *   unplaced_tails: int,
     *   proposals: RelocationProposal[]
     * }
     */
    public function receive(string $speciesCode, int $tails, int $weakTails): array
    {
        $this->registry->species($speciesCode); // 校验鱼种已登记
        if ($tails <= 0 || $weakTails < 0 || $weakTails > $tails) {
            throw new \InvalidArgumentException('进货尾数非法');
        }

        $placed = [];
        $remaining = $tails;
        $weakRemaining = $weakTails;

        foreach ($this->registry->allTanks() as $tank) {
            if ($remaining === 0) {
                break;
            }
            if ($tank->type !== TankType::Main) {
                continue;
            }
            $free = $tank->capacity - $this->registry->tankOccupancy($tank->id);
            if ($free === 0) {
                continue;
            }

            $take = min($free, $remaining);
            $takeWeak = min($weakRemaining, $take);
            $batch = new FishBatch(
                id: $this->registry->nextId('batch'),
                speciesCode: $speciesCode,
                tankId: $tank->id,
                healthyCount: $take - $takeWeak,
                weakCount: $takeWeak,
                receivedAt: $this->clock->now(),
            );
            $this->registry->saveBatch($batch);

            $placed[] = ['tank' => $tank->id, 'batch_id' => $batch->id, 'tails' => $take];
            $remaining -= $take;
            $weakRemaining -= $takeWeak;
        }

        return [
            'placed' => $placed,
            'unplaced_tails' => $remaining,
            'proposals' => $remaining > 0 ? $this->planner->plan() : [],
        ];
    }
}
