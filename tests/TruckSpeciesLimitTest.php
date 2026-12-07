<?php

declare(strict_types=1);

namespace App\Tests;

use App\Domain\Truck;

/**
 * 规则五:运输车一次最多两个鱼种,超出自动拆车次;同时受单车容量约束。
 */
final class TruckSpeciesLimitTest extends TestCase
{
    use MarketFixture;

    protected function setUp(): void
    {
        $this->buildMarket();
    }

    public function testThreeSpeciesOrderSplitsIntoTwoTrips(): void
    {
        $this->service->receiveFish('BASS', 30, 0);
        $this->service->receiveFish('CRAP', 30, 0);
        $this->service->receiveFish('CARP', 30, 0);
        $this->service->placeOrder('O-1', '大排档王姐', [
            ['species' => 'BASS', 'qty' => 30],
            ['species' => 'CRAP', 'qty' => 30],
            ['species' => 'CARP', 'qty' => 30],
        ]);

        $outcome = $this->service->dispatchOrders();

        $this->assertEquals(2, count($outcome['manifests']), '三个鱼种必须拆成两趟');
        foreach ($outcome['manifests'] as $manifest) {
            $this->assertTrue(
                count($manifest->trip->speciesCodes()) <= Truck::MAX_SPECIES_PER_TRIP,
                '每趟车次鱼种数不超过 2',
            );
        }
        $totalTails = array_sum(array_map(
            static fn ($m): int => $m->trip->totalTails(),
            $outcome['manifests'],
        ));
        $this->assertEquals(90, $totalTails, '全部鱼尾都要有车次承接');
    }

    public function testCapacityOverflowOpensAdditionalTrip(): void
    {
        // 车容量 80 尾,单种订单 100 尾 → 两趟车。
        $this->service->receiveFish('BASS', 100, 0);
        $this->service->placeOrder('O-1', '食堂老李', [['species' => 'BASS', 'qty' => 100]]);

        $outcome = $this->service->dispatchOrders();
        $this->assertEquals(2, count($outcome['manifests']));
        $this->assertEquals(80, $outcome['manifests'][0]->trip->totalTails());
        $this->assertEquals(20, $outcome['manifests'][1]->trip->totalTails());
    }

    public function testTwoSpeciesFitInOneTrip(): void
    {
        $this->service->receiveFish('BASS', 20, 0);
        $this->service->receiveFish('CRAP', 20, 0);
        $this->service->placeOrder('O-1', '夜宵摊赵哥', [
            ['species' => 'BASS', 'qty' => 20],
            ['species' => 'CRAP', 'qty' => 20],
        ]);

        $outcome = $this->service->dispatchOrders();
        $this->assertEquals(1, count($outcome['manifests']), '两个鱼种一趟车刚好');
        $this->assertEquals(2, count($outcome['manifests'][0]->trip->speciesCodes()));
    }
}
