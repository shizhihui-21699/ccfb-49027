<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\Dto\RelocationOrder;
use App\Domain\Enum\TankType;
use App\Domain\Exception\InvalidRelocationOrderException;
use App\Domain\Exception\TemperatureNotReadyException;
use App\Infrastructure\MarketRegistry;
use App\Support\Clock;

/**
 * 腾挪执行服务。
 *
 * 与 RelocationPlanner 的分工:规划器只提建议,本服务只执行人的指令。
 * 高峰期腾挪顺序由池长决定 —— 指令数组的顺序就是执行顺序,
 * 服务逐条做硬校验(池类型、温度、容量、存量),任何一条不过就整体中止。
 */
final class RelocationService
{
    public function __construct(
        private readonly MarketRegistry $registry,
        private readonly AcclimationService $acclimationService,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @param RelocationOrder[] $orders 池长拍板的腾挪指令,顺序即优先级
     * @return array<int, array{batch_id:string, source_tank:string, target_tank:string, tails:int}>
     */
    public function execute(array $orders): array
    {
        $results = [];
        foreach ($orders as $order) {
            $results[] = $this->executeOne($order);
        }

        return $results;
    }

    private function executeOne(RelocationOrder $order): array
    {
        $source = $this->registry->tank($order->sourceTankId);
        $target = $this->registry->tank($order->targetTankId);

        if ($source->type === TankType::Quarantine || $target->type === TankType::Quarantine) {
            throw new InvalidRelocationOrderException('检疫池不参与常规腾挪,死鱼处理请走 MortalityService');
        }
        if ($source->id === $target->id) {
            throw new InvalidRelocationOrderException('腾挪源池与目标池不能相同');
        }

        // 硬规则:备用池水温必须与原池相近(容差内),否则拒绝腾挪。
        if ($target->type === TankType::Backup
            && !$this->acclimationService->isTankReadyFor($target->id, $source->id)) {
            $task = $this->registry->latestPendingAcclimation($target->id);
            $eta = $task?->estimatedRemainingMinutes($target->temperatureC());
            throw new TemperatureNotReadyException(sprintf(
                '备用池 %s 当前 %.1f°C,原池 %s 当前 %.1f°C(容差 %.1f°C),水温未就绪%s,禁止腾挪',
                $target->name,
                $target->temperatureC(),
                $source->name,
                $source->temperatureC(),
                $this->acclimationService->toleranceC(),
                $eta !== null ? sprintf(',预计还需 %d 分钟', $eta) : '',
            ));
        }

        $batches = $this->registry->batchesInTank($source->id);
        $available = array_sum(array_map(static fn ($b): int => $b->totalCount(), $batches));
        if ($order->tailsToMove > $available) {
            throw new InvalidRelocationOrderException(sprintf(
                '源池 %s 存活鱼仅 %d 尾,无法腾挪 %d 尾',
                $source->name,
                $available,
                $order->tailsToMove,
            ));
        }

        $target->assertAccepts(
            $this->registry->tankOccupancy($target->id),
            $order->tailsToMove,
        );

        // 按体弱占比降序抽批次:腾挪时也优先把体弱鱼换到环境更宽松的池子。
        usort($batches, static function ($a, $b): int {
            $ratioA = $a->weakCount() / max(1, $a->totalCount());
            $ratioB = $b->weakCount() / max(1, $b->totalCount());
            return $ratioB <=> $ratioA;
        });

        $remaining = $order->tailsToMove;
        $movedBatchIds = [];
        foreach ($batches as $batch) {
            if ($remaining === 0) {
                break;
            }
            $take = min($remaining, $batch->totalCount());
            $newBatch = $batch->splitForTank(
                newBatchId: $this->registry->nextId('batch'),
                targetTankId: $target->id,
                n: $take,
                at: $this->clock->now(),
            );
            $this->registry->saveBatch($newBatch);
            $movedBatchIds[] = $newBatch->id;
            $remaining -= $take;
        }

        return [
            'batch_id' => implode(',', $movedBatchIds),
            'source_tank' => $source->id,
            'target_tank' => $target->id,
            'tails' => $order->tailsToMove,
        ];
    }
}
