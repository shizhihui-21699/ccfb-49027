<?php

declare(strict_types=1);

namespace App\Application\Dto;

use App\Domain\Trip;

/**
 * 一趟车次的配载明细,用于给司机和客户的交接单。
 */
final class TripManifest
{
    public function __construct(
        public readonly Trip $trip,
        public readonly string $orderId,
        public readonly string $customerName,
    ) {
    }

    public function toArray(): array
    {
        return [
            'trip' => $this->trip->id,
            'truck' => $this->trip->truck->plate,
            'order' => $this->orderId,
            'customer' => $this->customerName,
            'total_tails' => $this->trip->totalTails(),
            'species' => array_keys($this->trip->loads()),
            'loads' => $this->trip->loads(),
        ];
    }
}
