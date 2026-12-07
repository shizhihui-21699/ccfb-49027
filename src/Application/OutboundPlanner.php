<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\Dto\TripManifest;
use App\Domain\FishBatch;
use App\Domain\Order;
use App\Domain\Truck;
use App\Infrastructure\MarketRegistry;

/**
 * 出货配载规划。
 *
 * 两条业务规则同时生效:
 *  1. 老客户先到先得:严格按订单 receivedAt 顺序处理,前面的订单没满足,
 *     后面的订单一条鱼都拿不到(返回 blocked 列表,不做插队);
 *  2. 体弱鱼优先出货:同一订单行扣库存时,按体弱占比从高到低遍历批次,
 *     批次内部也是先扣 weak 再扣 healthy,避免体弱鱼在池里耗死;
 *  3. 运输车一次最多两个鱼种:超过两个鱼种或单车容量不够时自动拆车次。
 */
final class OutboundPlanner
{
    public function __construct(
        private readonly MarketRegistry $registry,
    ) {
    }

    /**
     * @return array{
     *   manifests: TripManifest[],
     *   blocked: array<int, array{order:string, customer:string, reason:string}>
     * }
     */
    public function planOutbound(): array
    {
        $trucks = $this->registry->trucks();
        if ($trucks === []) {
            throw new \App\Domain\Exception\SchedulingException('未登记任何运输车');
        }

        $manifests = [];
        $blocked = [];

        foreach ($this->registry->pendingOrdersChronological() as $order) {
            // 先校验整单可满足度:FCFS 下不允许跳过缺货订单给后面的客户配货。
            $shortage = $this->checkAvailability($order);
            if ($shortage !== null) {
                $blocked[] = [
                    'order' => $order->id,
                    'customer' => $order->customerName,
                    'reason' => $shortage,
                ];
                break;
            }

            $manifests = array_merge($manifests, $this->fulfillOrder($order, $trucks));
            $order->markFulfilled();
        }

        return ['manifests' => $manifests, 'blocked' => $blocked];
    }

    private function checkAvailability(Order $order): ?string
    {
        foreach ($order->lines() as $line) {
            $available = $this->registry->availableCount($line->speciesCode);
            if ($available < $line->quantity) {
                return sprintf(
                    '鱼种 %s 存量不足:需 %d 尾,市场存活仅 %d 尾',
                    $line->speciesCode,
                    $line->quantity,
                    $available,
                );
            }
        }

        return null;
    }

    /**
     * @param Truck[] $trucks
     * @return TripManifest[]
     */
    private function fulfillOrder(Order $order, array $trucks): array
    {
        $manifests = [];
        $tripIndex = 0;

        foreach ($order->lines() as $line) {
            $need = $line->quantity;

            // 体弱优先:批次按体弱占比降序,批次内 FishBatch::take 也是先弱后壮。
            foreach ($this->registry->batchesOfSpeciesWeakFirst($line->speciesCode) as $batch) {
                while ($need > 0 && !$batch->isExhausted()) {
                    $trip = $this->ensureOpenTrip($manifests, $order, $trucks, $tripIndex, $line->speciesCode);
                    $space = $trip->truck->capacityInTails - $trip->totalTails();
                    $take = min($need, $space, $batch->totalCount());

                    [$healthy, $weak] = $batch->take($take);
                    $trip->load($line->speciesCode, $healthy, $weak);
                    $need -= $take;
                }
            }

            if ($need > 0) {
                // 理论上 checkAvailability 已拦截,这里是防御性断言。
                throw new \LogicException(sprintf('订单 %s 配载过程中存量异常', $order->id));
            }
        }

        return $manifests;
    }

    /**
     * 取当前打开的车次;不存在、已满或会突破"两个鱼种"限制时开新车次(车辆循环使用)。
     *
     * @param TripManifest[] $manifests
     * @param Truck[] $trucks
     */
    private function ensureOpenTrip(
        array &$manifests,
        Order $order,
        array $trucks,
        int &$tripIndex,
        string $speciesCode,
    ): \App\Domain\Trip {
        if ($manifests !== []) {
            $last = $manifests[array_key_last($manifests)]->trip;
            if ($last->canAccept($speciesCode, 1)) {
                return $last;
            }
        }

        $truck = $trucks[$tripIndex % count($trucks)];
        $trip = new \App\Domain\Trip(
            id: $this->registry->nextId('trip'),
            truck: $truck,
            orderId: $order->id,
        );
        $manifests[] = new TripManifest($trip, $order->id, $order->customerName);
        ++$tripIndex;

        return $trip;
    }
}
