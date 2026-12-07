<?php

declare(strict_types=1);

namespace App\Domain\Service;

use App\Domain\FishBatch;
use App\Domain\Species;
use App\Infrastructure\MarketRegistry;

/**
 * 换水频率策略。
 *
 * 核心业务规则:混养同池时,按池里"最耗氧"的那种鱼定换水频率。
 * 耗氧速率越高,换水间隔越短。档位可按市场实测调整。
 */
final class WaterChangePolicy
{
    /**
     * 耗氧速率(gO2/kg/h)阈值 => 换水间隔(分钟),按阈值降序排列。
     * 速率高于 0.8 走 60 分钟档,0.5~0.8 走 90 分钟档,以此类推。
     */
    private const INTERVAL_BANDS = [
        ['threshold' => 0.8, 'intervalMinutes' => 60],   // 极高耗氧(如鲈鱼/乌鳢)
        ['threshold' => 0.5, 'intervalMinutes' => 90],   // 高耗氧
        ['threshold' => 0.3, 'intervalMinutes' => 120],  // 中等耗氧
        ['threshold' => 0.0, 'intervalMinutes' => 180],  // 低耗氧(如鲫鱼)
    ];

    public function __construct(private readonly MarketRegistry $registry)
    {
    }

    /**
     * 池中存活鱼种的最大耗氧速率;空池返回 null。
     */
    public function dominantOxygenRate(string $tankId): ?float
    {
        $batches = $this->registry->batchesInTank($tankId);
        if ($batches === []) {
            return null;
        }

        $rates = array_map(fn (FishBatch $b): float => $this->registry
            ->species($b->speciesCode)
            ->oxygenConsumptionRate, $batches);

        return max($rates);
    }

    /**
     * 换水间隔(分钟)。混养池取最耗氧鱼种对应档位。
     */
    public function intervalMinutes(string $tankId): ?int
    {
        $rate = $this->dominantOxygenRate($tankId);
        if ($rate === null) {
            return null;
        }

        foreach (self::INTERVAL_BANDS as $band) {
            if ($rate >= $band['threshold']) {
                return $band['intervalMinutes'];
            }
        }

        throw new \LogicException('换水档位配置异常,未匹配到任何区间');
    }

    /**
     * 找到决定换水频率的那个鱼种(最耗氧者),便于现场看板展示。
     */
    public function dominantSpecies(string $tankId): ?Species
    {
        $batches = $this->registry->batchesInTank($tankId);
        if ($batches === []) {
            return null;
        }

        $dominant = null;
        foreach ($batches as $batch) {
            $species = $this->registry->species($batch->speciesCode);
            if ($dominant === null || $species->oxygenConsumptionRate > $dominant->oxygenConsumptionRate) {
                $dominant = $species;
            }
        }

        return $dominant;
    }
}
