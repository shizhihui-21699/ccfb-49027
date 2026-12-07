<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * 运输车:车厢分隔数有限,一次最多装载两个鱼种。
 */
final class Truck
{
    public const MAX_SPECIES_PER_TRIP = 2;

    public function __construct(
        public readonly string $id,
        public readonly string $plate,
        public readonly int $capacityInTails,
    ) {
        if ($capacityInTails <= 0) {
            throw new \InvalidArgumentException('车厢容量必须为正数');
        }
    }
}
