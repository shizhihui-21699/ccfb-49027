<?php

declare(strict_types=1);

namespace App\Application\Dto;

/**
 * 池长下达的腾挪指令(人做决策,系统只校验和执行)。
 * 指令顺序即执行顺序。
 */
final class RelocationOrder
{
    public function __construct(
        public readonly string $sourceTankId,
        public readonly string $targetTankId,
        public readonly int $tailsToMove,
    ) {
        if ($tailsToMove <= 0) {
            throw new \InvalidArgumentException('腾挪尾数必须为正数');
        }
    }
}
