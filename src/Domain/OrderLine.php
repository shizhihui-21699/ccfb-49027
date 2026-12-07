<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * 老客户拿货订单行:要哪个鱼种、多少尾。
 */
final class OrderLine
{
    public function __construct(
        public readonly string $speciesCode,
        public readonly int $quantity,
    ) {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('订单数量必须为正数');
        }
    }
}
