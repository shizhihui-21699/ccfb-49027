<?php

declare(strict_types=1);

namespace App\Tests;

use App\Domain\Exception\QuarantineCapacityException;

/**
 * 规则三:死鱼立刻隔离检疫池,容量不足时显式告警。
 */
final class MortalityIsolationTest extends TestCase
{
    use MarketFixture;

    protected function setUp(): void
    {
        $this->buildMarket();
    }

    public function testDeadFishAreIsolatedImmediatelyAndTraced(): void
    {
        $result = $this->service->receiveFish('BASS', 50, 5);
        $batchId = $result['placed'][0]['batch_id'];

        $record = $this->service->reportDeadFish($batchId, 3, '浮头死亡');

        $this->assertEquals(3, $record->count);
        $this->assertEquals('M1', $record->fromTankId);
        $this->assertEquals('Q1', $record->quarantineTankId);
        $this->assertEquals(47, $this->registry->tankOccupancy('M1'), '死鱼立即从主池核销');
        $this->assertEquals(3, $this->registry->quarantineOccupancy('Q1'), '检疫池台账增加');
        $this->assertEquals(1, count($this->registry->quarantineRecords()));
    }

    public function testWeakFishDieFirstWithinBatch(): void
    {
        $result = $this->service->receiveFish('BASS', 50, 5);
        $batch = $this->registry->batch($result['placed'][0]['batch_id']);

        $this->service->reportDeadFish($batch->id, 4);
        $this->assertEquals(1, $batch->weakCount(), '5 尾体弱中 4 尾先记死亡');
        $this->assertEquals(45, $batch->healthyCount());
    }

    public function testQuarantineOverflowRaisesAlarmInsteadOfSilentDrop(): void
    {
        // 检疫池容量只有 20 尾。
        $r1 = $this->service->receiveFish('BASS', 100, 0);
        $r2 = $this->service->receiveFish('CRAP', 100, 0);
        $this->service->reportDeadFish($r1['placed'][0]['batch_id'], 12);
        $this->service->reportDeadFish($r2['placed'][0]['batch_id'], 8); // 正好 20,满

        $this->expectException(
            QuarantineCapacityException::class,
            fn () => $this->service->reportDeadFish($r1['placed'][0]['batch_id'], 1),
            '检疫池溢出必须告警',
        );
    }
}
