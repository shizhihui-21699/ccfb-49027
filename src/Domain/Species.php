<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * 鱼种。
 *
 * 关键字段是 oxygenConsumptionRate:单位 gO2/kg/小时的耗氧速率。
 * 混养池换水频率由池中所有鱼种的最大耗氧速率决定(见 WaterChangePolicy)。
 */
final class Species
{
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly float $oxygenConsumptionRate,
    ) {
        if ($oxygenConsumptionRate <= 0) {
            throw new \InvalidArgumentException('耗氧速率必须为正数');
        }
    }
}
