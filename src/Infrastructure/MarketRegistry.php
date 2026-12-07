<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\AcclimationTask;
use App\Domain\FishBatch;
use App\Domain\Order;
use App\Domain\QuarantineRecord;
use App\Domain\Species;
use App\Domain\Tank;
use App\Domain\Truck;

/**
 * 进程内仓储。生产环境可替换为数据库实现,服务层只依赖本类的公开方法。
 */
final class MarketRegistry
{
    /** @var array<string, Species> */
    private array $species = [];

    /** @var array<string, Tank> */
    private array $tanks = [];

    /** @var array<string, FishBatch> */
    private array $batches = [];

    /** @var AcclimationTask[] */
    private array $acclimationTasks = [];

    /** @var QuarantineRecord[] */
    private array $quarantineRecords = [];

    /** @var array<string, Order> */
    private array $orders = [];

    /** @var array<string, Truck> */
    private array $trucks = [];

    private int $idSequence = 0;

    public function nextId(string $prefix): string
    {
        return sprintf('%s-%04d', $prefix, ++$this->idSequence);
    }

    public function saveSpecies(Species $species): void
    {
        $this->species[$species->code] = $species;
    }

    public function species(string $code): Species
    {
        return $this->species[$code] ?? throw new \OutOfBoundsException(sprintf('未知鱼种: %s', $code));
    }

    /**
     * @return array<string, Species>
     */
    public function allSpecies(): array
    {
        return $this->species;
    }

    public function saveTank(Tank $tank): void
    {
        $this->tanks[$tank->id] = $tank;
    }

    public function tank(string $id): Tank
    {
        return $this->tanks[$id] ?? throw new \OutOfBoundsException(sprintf('未知暂养池: %s', $id));
    }

    /**
     * @return array<string, Tank>
     */
    public function allTanks(): array
    {
        return $this->tanks;
    }

    public function saveBatch(FishBatch $batch): void
    {
        $this->batches[$batch->id] = $batch;
    }

    public function batch(string $id): FishBatch
    {
        return $this->batches[$id] ?? throw new \OutOfBoundsException(sprintf('未知批次: %s', $id));
    }

    /**
     * @return FishBatch[]
     */
    public function batchesInTank(string $tankId): array
    {
        return array_values(array_filter(
            $this->batches,
            static fn (FishBatch $b): bool => $b->tankId === $tankId && !$b->isExhausted(),
        ));
    }

    /**
     * 全市场某鱼种的存活尾数。
     */
    public function availableCount(string $speciesCode): int
    {
        return array_sum(array_map(
            static fn (FishBatch $b): int => $b->totalCount(),
            array_filter($this->batches, static fn (FishBatch $b): bool => $b->speciesCode === $speciesCode),
        ));
    }

    /**
     * 某鱼种的所有存活批次(按体弱占比从高到低,保证体弱优先出货)。
     *
     * @return FishBatch[]
     */
    public function batchesOfSpeciesWeakFirst(string $speciesCode): array
    {
        $list = array_values(array_filter(
            $this->batches,
            static fn (FishBatch $b): bool => $b->speciesCode === $speciesCode && !$b->isExhausted(),
        ));
        usort($list, static function (FishBatch $a, FishBatch $b): int {
            $ratioA = $a->weakCount() / max(1, $a->totalCount());
            $ratioB = $b->weakCount() / max(1, $b->totalCount());;
            return [$ratioB, $a->receivedAt, $a->id] <=> [$ratioA, $b->receivedAt, $b->id];
        });

        return $list;
    }

    public function tankOccupancy(string $tankId): int
    {
        return array_sum(array_map(
            static fn (FishBatch $b): int => $b->totalCount(),
            $this->batchesInTank($tankId),
        ));
    }

    /**
     * 检疫池占用:检疫池内不存在活鱼批次,占用来自隔离留痕的死鱼尾数。
     */
    public function quarantineOccupancy(string $tankId): int
    {
        return array_sum(array_map(
            static fn (QuarantineRecord $r): int => $r->quarantineTankId === $tankId ? $r->count : 0,
            $this->quarantineRecords,
        ));
    }

    public function saveAcclimationTask(AcclimationTask $task): void
    {
        $this->acclimationTasks[$task->id] = $task;
    }

    /**
     * @return AcclimationTask[]
     */
    public function acclimationTasksForTank(string $tankId): array
    {
        return array_values(array_filter(
            $this->acclimationTasks,
            static fn (AcclimationTask $t): bool => $t->tankId === $tankId,
        ));
    }

    public function latestPendingAcclimation(string $tankId): ?AcclimationTask
    {
        $pending = array_values(array_filter(
            $this->acclimationTasks,
            static fn (AcclimationTask $t): bool => $t->tankId === $tankId
                && $t->status() === \App\Domain\Enum\AcclimationStatus::Pending,
        ));

        return $pending === [] ? null : $pending[array_key_last($pending)];
    }

    public function addQuarantineRecord(QuarantineRecord $record): void
    {
        $this->quarantineRecords[] = $record;
    }

    /**
     * @return QuarantineRecord[]
     */
    public function quarantineRecords(): array
    {
        return $this->quarantineRecords;
    }

    public function saveOrder(Order $order): void
    {
        $this->orders[$order->id] = $order;
    }

    public function order(string $id): Order
    {
        return $this->orders[$id] ?? throw new \OutOfBoundsException(sprintf('未知订单: %s', $id));
    }

    /**
     * 按到单时刻升序的未完成订单(先到先得)。
     *
     * @return Order[]
     */
    public function pendingOrdersChronological(): array
    {
        $list = array_values(array_filter(
            $this->orders,
            static fn (Order $o): bool => !$o->isFulfilled(),
        ));
        usort($list, static fn (Order $a, Order $b): int => [$a->receivedAt, $a->id] <=> [$b->receivedAt, $b->id]);

        return $list;
    }

    public function saveTruck(Truck $truck): void
    {
        $this->trucks[$truck->id] = $truck;
    }

    /**
     * @return Truck[]
     */
    public function trucks(): array
    {
        return array_values($this->trucks);
    }
}
