<?php

declare(strict_types=1);

namespace App\Tests;

use App\Application\SchedulingService;
use App\Domain\Enum\TankType;
use App\Infrastructure\MarketRegistry;
use App\Support\SimulationClock;

/**
 * 标准测试市场:
 *  鱼种:鲈鱼(高耗氧 1.0)、鲫鱼(低耗氧 0.25)、草鱼(中耗氧 0.45)
 *  主池:M1/M2 各 100 尾;备用池:B1/B2 各 60 尾(初始常温 22°C);
 *  检疫池:Q1 容量 20 尾。
 */
trait MarketFixture
{
    protected SimulationClock $clock;
    protected SchedulingService $service;
    protected MarketRegistry $registry;

    protected function buildMarket(): void
    {
        $this->clock = new SimulationClock(new \DateTimeImmutable('2026-12-08 02:00:00'));
        $this->registry = new MarketRegistry();
        $this->service = new SchedulingService($this->registry, $this->clock, temperatureToleranceC: 1.0);

        $this->service->registerSpecies('BASS', '鲈鱼', 1.0);
        $this->service->registerSpecies('CRAP', '鲫鱼', 0.25);
        $this->service->registerSpecies('CARP', '草鱼', 0.45);

        $this->service->registerTank('M1', '主池一号', TankType::Main, 100, 18.0);
        $this->service->registerTank('M2', '主池二号', TankType::Main, 100, 18.0);
        $this->service->registerTank('B1', '备用池一号', TankType::Backup, 60, 22.0);
        $this->service->registerTank('B2', '备用池二号', TankType::Backup, 60, 22.0);
        $this->service->registerTank('Q1', '检疫池', TankType::Quarantine, 20, 16.0);

        $this->service->registerTruck('T1', '沪A-FISH1', 80);
        $this->service->registerTruck('T2', '沪A-FISH2', 80);
    }
}
