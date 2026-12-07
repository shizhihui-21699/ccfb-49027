<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * 检疫隔离记录:死鱼(或病鱼)从主池转入检疫池的留痕。
 */
final class QuarantineRecord
{
    public function __construct(
        public readonly string $id,
        public readonly string $speciesCode,
        public readonly string $fromTankId,
        public readonly string $quarantineTankId,
        public readonly int $count,
        public readonly \DateTimeImmutable $at,
        public readonly string $reason,
    ) {
    }
}
