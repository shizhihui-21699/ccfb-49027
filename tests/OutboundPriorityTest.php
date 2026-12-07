<?php

declare(strict_types=1);

namespace App\Tests;

/**
 * 规则四:老客户先到先得,同一订单体弱鱼优先出货。
 */
final class OutboundPriorityTest extends TestCase
{
    use MarketFixture;

    protected function setUp(): void
    {
        $this->buildMarket();
    }

    public function testOrdersServedStrictlyFirstComeFirstServed(): void
    {
        $this->service->receiveFish('BASS', 100, 0);

        $this->clock->advance(1);
        $this->service->placeOrder('O-1', '先到客户', [['species' => 'BASS', 'qty' => 80]]);
        $this->clock->advance(1);
        $this->service->placeOrder('O-2', '后到客户', [['species' => 'BASS', 'qty' => 40]]);

        $outcome = $this->service->dispatchOrders();

        // 第一单 80 尾满足后只剩 20 尾,第二单要 40 尾 → 阻塞,且没有任何配载给它。
        $this->assertEquals(1, count($outcome['manifests']), '只有第一单出车');
        $this->assertEquals('O-1', $outcome['manifests'][0]->orderId);
        $this->assertEquals(1, count($outcome['blocked']));
        $this->assertEquals('O-2', $outcome['blocked'][0]['order']);
        $this->assertEquals(20, $this->registry->availableCount('BASS'), '剩余鱼未被后单截胡');
        $this->assertTrue($this->registry->order('O-1')->isFulfilled());
        $this->assertFalse($this->registry->order('O-2')->isFulfilled());
    }

    public function testWeakFishShippedBeforeHealthyOnes(): void
    {
        // 两批鲈鱼:批 A 体弱比例高,批 B 全健壮。
        $a = $this->service->receiveFish('BASS', 40, 30); // 10 壮 + 30 弱
        $b = $this->service->receiveFish('BASS', 40, 0);  // 40 壮
        $this->service->placeOrder('O-1', '老张', [['species' => 'BASS', 'qty' => 50]]);

        $this->service->dispatchOrders();

        $batchA = $this->registry->batch($a['placed'][0]['batch_id']);
        $batchB = $this->registry->batch($b['placed'][0]['batch_id']);
        $this->assertEquals(0, $batchA->totalCount(), '体弱比例高的批次应先清空');
        $this->assertEquals(30, $batchB->totalCount(), '只从健壮批次补 10 尾');
        $this->assertEquals(30, $batchB->healthyCount());
    }

    public function testShortageBlocksWholeQueueAtThatOrder(): void
    {
        $this->service->receiveFish('CRAP', 20, 0);
        $this->service->placeOrder('O-1', '客户甲', [['species' => 'CRAP', 'qty' => 25]]);
        $this->clock->advance(1);
        $this->service->placeOrder('O-2', '客户乙', [['species' => 'CRAP', 'qty' => 5]]);

        $outcome = $this->service->dispatchOrders();
        $this->assertEquals([], $outcome['manifests'], '缺货点之前也不放行(整单原子)');
        $this->assertEquals('O-1', $outcome['blocked'][0]['order']);
    }
}
