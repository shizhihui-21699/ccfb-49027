<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\Dto\RelocationOrder;
use App\Application\Dto\RelocationProposal;
use App\Application\Dto\TripManifest;
use App\Domain\Order;
use App\Domain\OrderLine;
use App\Domain\QuarantineRecord;
use App\Domain\Species;
use App\Domain\Tank;
use App\Domain\Truck;
use App\Infrastructure\MarketRegistry;
use App\Support\Clock;

/**
 * 暂养调度门面:把各领域服务组装成一个对外入口,
 * CLI / HTTP 控制器只依赖本类,不直接拼装内部服务。
 */
final class SchedulingService
{
    public readonly WaterChangeBoard $waterBoard;
    public readonly AcclimationService $acclimation;
    public readonly RelocationPlanner $planner;
    public readonly RelocationService $relocation;
    public readonly IntakeService $intake;
    public readonly MortalityService $mortality;
    public readonly OutboundPlanner $outbound;

    public function __construct(
        public readonly MarketRegistry $registry,
        private readonly Clock $clock,
        float $temperatureToleranceC = 1.0,
    ) {
        $this->acclimation = new AcclimationService($registry, $clock, $temperatureToleranceC);
        $this->planner = new RelocationPlanner($registry, $this->acclimation);
        $this->relocation = new RelocationService($registry, $this->acclimation, $clock);
        $this->intake = new IntakeService($registry, $this->planner, $clock);
        $this->mortality = new MortalityService($registry, $clock);
        $this->outbound = new OutboundPlanner($registry);
        $this->waterBoard = new WaterChangeBoard($registry);
    }

    public function clock(): Clock
    {
        return $this->clock;
    }

    public function registerSpecies(string $code, string $name, float $oxygenRate): Species
    {
        $species = new Species($code, $name, $oxygenRate);
        $this->registry->saveSpecies($species);

        return $species;
    }

    public function registerTank(string $id, string $name, \App\Domain\Enum\TankType $type, int $capacity, float $temperatureC): Tank
    {
        $tank = new Tank($id, $name, $type, $capacity, $temperatureC);
        $this->registry->saveTank($tank);

        return $tank;
    }

    public function registerTruck(string $id, string $plate, int $capacity): Truck
    {
        $truck = new Truck($id, $plate, $capacity);
        $this->registry->saveTruck($truck);

        return $truck;
    }

    public function placeOrder(string $id, string $customer, array $lines): Order
    {
        $orderLines = array_map(
            static fn (array $l): OrderLine => new OrderLine($l['species'], $l['qty']),
            $lines,
        );
        $order = new Order($id, $customer, $orderLines, $this->clock->now());
        $this->registry->saveOrder($order);

        return $order;
    }

    public function receiveFish(string $speciesCode, int $tails, int $weakTails): array
    {
        return $this->intake->receive($speciesCode, $tails, $weakTails);
    }

    /**
     * @return RelocationProposal[]
     */
    public function relocationSuggestions(): array
    {
        return $this->planner->plan();
    }

    public function warmUpBackup(string $backupTankId, string $sourceTankId, float $ratePerMinute = 0.2): \App\Domain\AcclimationTask
    {
        return $this->acclimation->startAcclimation($backupTankId, $sourceTankId, $ratePerMinute);
    }

    /**
     * @param RelocationOrder[] $orders 池长拍板的指令,顺序即腾挪顺序
     */
    public function executeRelocations(array $orders): array
    {
        return $this->relocation->execute($orders);
    }

    public function reportDeadFish(string $batchId, int $deadCount, string $reason = '病死'): QuarantineRecord
    {
        return $this->mortality->isolateDeadFish($batchId, $deadCount, $reason);
    }

    /**
     * @return array{manifests: TripManifest[], blocked: array<int, array<string, string>>}
     */
    public function dispatchOrders(): array
    {
        return $this->outbound->planOutbound();
    }
}
