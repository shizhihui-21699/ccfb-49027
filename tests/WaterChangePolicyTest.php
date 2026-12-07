<?php

declare(strict_types=1);

namespace App\Tests;

use App\Domain\Service\WaterChangePolicy;

/**
 * 规则一:混养同池按最耗氧鱼种定换水频率。
 */
final class WaterChangePolicyTest extends TestCase
{
    use MarketFixture;

    protected function setUp(): void
    {
        $this->buildMarket();
    }

    public function testSingleSpeciesTankUsesItsOwnBand(): void
    {
        // 鲫鱼耗氧 0.25 < 0.3,落入最低档 180 分钟。
        $this->service->receiveFish('CRAP', 30, 0);
        $policy = new WaterChangePolicy($this->registry);

        $this->assertEquals(180, $policy->intervalMinutes('M1'), '鲫鱼单养换水间隔');
        $this->assertEquals('鲫鱼', $policy->dominantSpecies('M1')->name);
    }

    public function testMixedTankUsesMostOxygenHungrySpecies(): void
    {
        // M1 同时进鲫鱼(0.25)和鲈鱼(1.0):换水频率必须按鲈鱼走 60 分钟档。
        $this->service->receiveFish('CRAP', 30, 0);
        $this->service->receiveFish('BASS', 20, 0);

        $policy = new WaterChangePolicy($this->registry);
        $this->assertAlmostEquals(1.0, $policy->dominantOxygenRate('M1'), label: '最大耗氧速率');
        $this->assertEquals(60, $policy->intervalMinutes('M1'), '混养池按鲈鱼定频率');
        $this->assertEquals('鲈鱼', $policy->dominantSpecies('M1')->name);
    }

    public function testEmptyTankHasNoInterval(): void
    {
        $policy = new WaterChangePolicy($this->registry);
        $this->assertEquals(null, $policy->intervalMinutes('M2'), '空池不需要换水计划');
    }

    public function testRemovingHighOxygenSpeciesRelaxesInterval(): void
    {
        $this->service->receiveFish('CRAP', 30, 0);
        $this->service->receiveFish('BASS', 10, 0);
        $policy = new WaterChangePolicy($this->registry);
        $this->assertEquals(60, $policy->intervalMinutes('M1'));

        // 鲈鱼全部出货后,频率应回落到鲫鱼档位。
        foreach ($this->registry->batchesInTank('M1') as $batch) {
            if ($batch->speciesCode === 'BASS') {
                $batch->take($batch->totalCount());
            }
        }
        $this->assertEquals(180, $policy->intervalMinutes('M1'), '鲈鱼走后换水间隔回落');
    }
}
