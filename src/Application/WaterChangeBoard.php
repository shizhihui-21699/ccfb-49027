<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Enum\TankType;
use App\Domain\Service\WaterChangePolicy;
use App\Infrastructure\MarketRegistry;

/**
 * 换水看板:为每个有鱼的池子汇总换水频率与决定频率的鱼种。
 */
final class WaterChangeBoard
{
    private WaterChangePolicy $policy;

    public function __construct(private readonly MarketRegistry $registry)
    {
        $this->policy = new WaterChangePolicy($registry);
    }

    /**
     * @return array<int, array{tank:string, name:string, dominant_species:?string, max_oxygen_rate:?float, interval_minutes:?int}>
     */
    public function snapshot(): array
    {
        $rows = [];
        foreach ($this->registry->allTanks() as $tank) {
            if ($tank->type === TankType::Quarantine) {
                continue;
            }
            $dominant = $this->policy->dominantSpecies($tank->id);
            $rows[] = [
                'tank' => $tank->id,
                'name' => $tank->name,
                'dominant_species' => $dominant?->name,
                'max_oxygen_rate' => $this->policy->dominantOxygenRate($tank->id),
                'interval_minutes' => $this->policy->intervalMinutes($tank->id),
            ];
        }

        return $rows;
    }
}
