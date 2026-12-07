<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * 客户订单。
 *
 * 老客户讲究先到先得:receivedAt 即排队时刻,
 * OutboundPlanner 严格按 receivedAt 先后处理,不做客户插队。
 */
final class Order
{
    private bool $fulfilled = false;

    /** @var OrderLine[] */
    private array $lines;

    /**
     * @param OrderLine[] $lines
     */
    public function __construct(
        public readonly string $id,
        public readonly string $customerName,
        array $lines,
        public readonly \DateTimeImmutable $receivedAt,
    ) {
        if ($lines === []) {
            throw new \InvalidArgumentException('订单至少包含一个订单行');
        }
        $this->lines = array_values($lines);
    }

    /**
     * @return OrderLine[]
     */
    public function lines(): array
    {
        return $this->lines;
    }

    public function isFulfilled(): bool
    {
        return $this->fulfilled;
    }

    public function markFulfilled(): void
    {
        $this->fulfilled = true;
    }
}
