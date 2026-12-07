<?php

declare(strict_types=1);

namespace App\Tests;

use App\Application\Dto\RelocationOrder;
use App\Domain\Exception\InvalidRelocationOrderException;
use App\Domain\Exception\TemperatureNotReadyException;

/**
 * 规则六:高峰期腾挪顺序由池长拍板。
 * 规划器只出建议,服务不自动执行;池长的指令逐条受硬规则校验。
 */
final class PlannerVsForemanTest extends TestCase
{
    use MarketFixture;

    protected function setUp(): void
    {
        $this->buildMarket();
    }

    public function testPlannerOnlyAdvisesAndDoesNotMoveFish(): void
    {
        // M1 装满 100 尾触发腾挪建议。
        $this->service->receiveFish('BASS', 100, 0);
        $proposals = $this->service->relocationSuggestions();

        $this->assertTrue(count($proposals) >= 1, '满员主池应产生建议');
        $this->assertFalse($proposals[0]->temperatureReady, '未调温的备用池必须标记为未就绪');
        $this->assertEquals(100, $this->registry->tankOccupancy('M1'), '仅出建议,鱼没有被搬动');
        $this->assertEquals(0, $this->registry->tankOccupancy('B1'));
    }

    public function testForemanOrderIsRejectedWhenTargetNotWarmed(): void
    {
        $this->service->receiveFish('BASS', 100, 0);

        $this->expectException(
            TemperatureNotReadyException::class,
            fn () => $this->service->executeRelocations([new RelocationOrder('M1', 'B1', 20)]),
            '池长也不能绕过调温硬规则',
        );
    }

    public function testForemanCanChooseDifferentBackupThanSuggested(): void
    {
        $this->service->receiveFish('BASS', 100, 0);

        // 池长不采纳建议的 B1,指定先调 B2 再往 B2 腾挪。
        $this->service->warmUpBackup('B2', 'M1', 0.5);
        $this->clock->advance(10);
        $this->service->acclimation->tick(10);

        $result = $this->service->executeRelocations([new RelocationOrder('M1', 'B2', 25)]);
        $this->assertEquals('B2', $result[0]['target_tank']);
        $this->assertEquals(75, $this->registry->tankOccupancy('M1'));
        $this->assertEquals(25, $this->registry->tankOccupancy('B2'));
        $this->assertEquals(0, $this->registry->tankOccupancy('B1'), '建议的 B1 未被使用');
    }

    public function testForemanSequenceExecutesInGivenOrder(): void
    {
        // M1、M2 都满员;池长要求先处理 M2(与占用率建议顺序相反)。
        $this->service->receiveFish('BASS', 100, 0);
        $this->service->receiveFish('CRAP', 100, 0);

        $this->service->warmUpBackup('B1', 'M2', 0.5);
        $this->service->warmUpBackup('B2', 'M1', 0.5);
        $this->clock->advance(10);
        $this->service->acclimation->tick(10);

        $results = $this->service->executeRelocations([
            new RelocationOrder('M2', 'B1', 10), // 池长拍板:M2 优先
            new RelocationOrder('M1', 'B2', 10),
        ]);

        $this->assertEquals('M2', $results[0]['source_tank'], '指令顺序即执行顺序');
        $this->assertEquals('M1', $results[1]['source_tank']);
    }

    public function testQuarantineTankCannotBeRelocationTarget(): void
    {
        $this->service->receiveFish('BASS', 50, 0);

        $this->expectException(
            InvalidRelocationOrderException::class,
            fn () => $this->service->executeRelocations([new RelocationOrder('M1', 'Q1', 5)]),
            '检疫池不能当备用池用',
        );
    }
}
