<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exception\SchedulingException;

/**
 * 一次运输车次:一辆车跑一趟的配载结果。
 * 硬约束:车次数组内 distinct 鱼种数 <= Truck::MAX_SPECIES_PER_TRIP。
 */
final class Trip
{
    /** @var array<string, array{healthy:int, weak:int}> speciesCode => 尾数明细 */
    private array $loads = [];

    private int $totalTails = 0;

    public function __construct(
        public readonly string $id,
        public readonly Truck $truck,
        public readonly string $orderId,
    ) {
    }

    public function canAccept(string $speciesCode, int $tails): bool
    {
        if ($tails <= 0) {
            return false;
        }
        if ($this->totalTails + $tails > $this->truck->capacityInTails) {
            return false;
        }
        if (!isset($this->loads[$speciesCode]) && count($this->loads) >= Truck::MAX_SPECIES_PER_TRIP) {
            return false;
        }

        return true;
    }

    public function load(string $speciesCode, int $healthy, int $weak): void
    {
        $tails = $healthy + $weak;
        if (!$this->canAccept($speciesCode, $tails)) {
            throw new SchedulingException(sprintf(
                '车次 %s 无法装载鱼种 %s %d 尾(容量或两鱼种分隔限制)',
                $this->id,
                $speciesCode,
                $tails,
            ));
        }

        $current = $this->loads[$speciesCode] ?? ['healthy' => 0, 'weak' => 0];
        $current['healthy'] += $healthy;
        $current['weak'] += $weak;
        $this->loads[$speciesCode] = $current;
        $this->totalTails += $tails;
    }

    /**
     * @return array<string, array{healthy:int, weak:int}>
     */
    public function loads(): array
    {
        return $this->loads;
    }

    public function totalTails(): int
    {
        return $this->totalTails;
    }

    /**
     * @return string[]
     */
    public function speciesCodes(): array
    {
        return array_keys($this->loads);
    }
}
