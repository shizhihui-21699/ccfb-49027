<?php

declare(strict_types=1);

namespace App\Tests;

use App\Application\Dto\RelocationOrder;
use App\Domain\Exception\TemperatureNotReadyException;

/**
 * 规则二:备用池水温提前调到与原池相近才能腾挪。
 */
final class RelocationTemperatureTest extends TestCase
{
    use MarketFixture;

    protected function setUp(): void
    {
        $this->buildMarket();
    }

    public function testRelocationRejectedBeforeTemperatureReady(): void
    {
        $this->service->receiveFish('BASS', 100, 0); // M1 满员
        // B1 22°C vs M1 18°C,容差 1°C,未调温直接腾挪必须被拒。
        $this->assertFalse($this->service->acclimation->isTankReadyFor('B1', 'M1'));

        $this->expectException(
            TemperatureNotReadyException::class,
            fn () => $this->service->executeRelocations([new RelocationOrder('M1', 'B1', 20)]),
            '未调温腾挪',
        );
        $this->assertEquals(100, $this->registry->tankOccupancy('M1'), '拒绝后源池尾数不变');
        $this->assertEquals(0, $this->registry->tankOccupancy('B1'));
    }

    public function testRelocationAllowedAfterAcclimationCompletes(): void
    {
        $this->service->receiveFish('BASS', 100, 0);
        $task = $this->service->warmUpBackup('B1', 'M1', ratePerMinute: 0.5);
        $this->assertFalse($task->isReady($this->registry->tank('B1')->temperatureC(), 1.0));

        // 调温速率 0.5°C/min,4°C 温差需要 8 分钟;推进 10 分钟后必然就绪。
        $this->clock->advance(10);
        $this->service->acclimation->tick(10);

        $this->assertTrue($this->service->acclimation->isTankReadyFor('B1', 'M1'));
        $result = $this->service->executeRelocations([new RelocationOrder('M1', 'B1', 20)]);
        $this->assertEquals(20, $result[0]['tails']);
        $this->assertEquals(80, $this->registry->tankOccupancy('M1'));
        $this->assertEquals(20, $this->registry->tankOccupancy('B1'));
    }

    public function testTargetTankCapacityEnforced(): void
    {
        $this->service->receiveFish('BASS', 100, 0);
        $this->service->warmUpBackup('B1', 'M1', 0.5);
        $this->clock->advance(10);
        $this->service->acclimation->tick(10);

        $this->expectException(
            \App\Domain\Exception\TankFullException::class,
            fn () => $this->service->executeRelocations([new RelocationOrder('M1', 'B1', 61)]),
            '超过备用池容量',
        );
    }
}
