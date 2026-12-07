<?php

declare(strict_types=1);

/**
 * 凌晨进货高峰端到端演示。
 * 运行: php demo/peak_hour_demo.php
 */

require __DIR__ . '/../vendor/autoload.php';

use App\Application\Dto\RelocationOrder;
use App\Application\SchedulingService;
use App\Domain\Enum\TankType;
use App\Domain\Exception\TemperatureNotReadyException;
use App\Infrastructure\MarketRegistry;
use App\Support\SimulationClock;

function line(string $text = ''): void
{
    echo $text . "\n";
}
function section(string $title): void
{
    line("\n" . str_repeat('=', 64));
    echo $title . "\n";
    line(str_repeat('=', 64));
}

$clock = new SimulationClock(new DateTimeImmutable('2026-12-08 02:00:00'));
$service = new SchedulingService(new MarketRegistry(), $clock, temperatureToleranceC: 1.0);
$registry = $service->registry;

// ---------- 市场基础档案 ----------
$service->registerSpecies('BASS', '鲈鱼', 1.0);    // 高耗氧
$service->registerSpecies('CRAP', '鲫鱼', 0.25);   // 低耗氧
$service->registerSpecies('CARP', '草鱼', 0.45);   // 中耗氧

$service->registerTank('M1', '主池一号', TankType::Main, 100, 18.0);
$service->registerTank('M2', '主池二号', TankType::Main, 100, 18.0);
$service->registerTank('B1', '备用池一号', TankType::Backup, 60, 22.0);
$service->registerTank('B2', '备用池二号', TankType::Backup, 60, 22.0);
$service->registerTank('Q1', '检疫池', TankType::Quarantine, 20, 16.0);

$service->registerTruck('T1', '沪A-FISH1', 80);
$service->registerTruck('T2', '沪A-FISH2', 80);

section('02:00 第一波进货:60 尾鲫鱼 + 40 尾鲈鱼混入主池一号');
$r1 = $service->receiveFish('CRAP', 60, 8);
$r2 = $service->receiveFish('BASS', 40, 5);
line(sprintf('鲫鱼入池: %s', json_encode($r1['placed'], JSON_UNESCAPED_UNICODE)));
line(sprintf('鲈鱼入池: %s', json_encode($r2['placed'], JSON_UNESCAPED_UNICODE)));

section('换水看板:混养池按最耗氧的鲈鱼定频率');
foreach ($service->waterBoard->snapshot() as $row) {
    if ($row['interval_minutes'] === null) {
        continue;
    }
    line(sprintf(
        '  %s: 决定鱼种=%s(耗氧 %.2f) → 每 %d 分钟换水一次',
        $row['name'],
        $row['dominant_species'],
        $row['max_oxygen_rate'],
        $row['interval_minutes'],
    ));
}

section('02:20 第二波进货:120 尾草鱼,主池容量告急');
$clock->advance(20);
$intake = $service->receiveFish('CARP', 120, 15);
line(sprintf('已安置 %d 尾,未安置 %d 尾', array_sum(array_column($intake['placed'], 'tails')), $intake['unplaced_tails']));

line("\n系统给出腾挪建议(只建议,不执行):");
foreach ($service->relocationSuggestions() as $proposal) {
    line('  - ' . $proposal->reason . sprintf(
        ' [水温就绪:%s%s]',
        $proposal->temperatureReady ? '是' : '否',
        $proposal->estimatedReadyInMinutes !== null ? ",预计 {$proposal->estimatedReadyInMinutes} 分钟" : '',
    ));
}

section('池长尝试立刻腾挪 → 被硬规则拦下(备用池 22°C,原池 18°C)');
try {
    $service->executeRelocations([new RelocationOrder('M2', 'B1', 20)]);
} catch (TemperatureNotReadyException $e) {
    line('  拦截原因: ' . $e->getMessage());
}

section('02:25 池长下达调温任务(0.5°C/分钟),等待备用池就绪');
$clock->advance(5);
$service->warmUpBackup('B1', 'M2', ratePerMinute: 0.5);
line('  调温任务已建立,推进时钟 10 分钟……');
$clock->advance(10);
$service->acclimation->tick(10);
line(sprintf('  备用池一号当前水温: %.1f°C(目标 18.0°C,容差 ±1.0°C)', $registry->tank('B1')->temperatureC()));

section('02:35 池长拍板腾挪顺序:先 M2→B1 腾 20 尾,安置剩余进货');
$moved = $service->executeRelocations([new RelocationOrder('M2', 'B1', 20)]);
line('  执行结果: ' . json_encode($moved, JSON_UNESCAPED_UNICODE));
$left = $service->receiveFish('CARP', $intake['unplaced_tails'], 0);
line(sprintf('  剩余草鱼再次入池:安置 %d 尾,未安置 %d 尾',
    array_sum(array_column($left['placed'], 'tails')), $left['unplaced_tails']));

section('03:00 巡检发现主池一号 3 尾鲈鱼死亡 → 立即隔离检疫池');
$clock->advance(25);
$bassBatch = null;
foreach ($registry->batchesInTank('M1') as $batch) {
    if ($batch->speciesCode === 'BASS') {
        $bassBatch = $batch;
        break;
    }
}
$record = $service->reportDeadFish($bassBatch->id, 3, '浮头死亡');
line(sprintf('  隔离记录 %s:%s %d 尾从 %s 转入 %s,原因:%s',
    $record->id, $record->speciesCode, $record->count,
    $record->fromTankId, $record->quarantineTankId, $record->reason));
line(sprintf('  主池一号现存 %d 尾,检疫池占用 %d 尾',
    $registry->tankOccupancy('M1'), $registry->quarantineOccupancy('Q1')));

section('03:10 老客户下单:先到先得 + 体弱优先 + 每车最多两鱼种');
$clock->advance(10);
$service->placeOrder('O-1', '大排档王姐', [
    ['species' => 'BASS', 'qty' => 30],
    ['species' => 'CRAP', 'qty' => 30],
    ['species' => 'CARP', 'qty' => 30],
]);
$clock->advance(2);
$service->placeOrder('O-2', '食堂老李', [['species' => 'BASS', 'qty' => 60]]);

$outcome = $service->dispatchOrders();
foreach ($outcome['manifests'] as $manifest) {
    line(sprintf(
        '  车次 %s(%s)服务 %s:鱼种 %s,共 %d 尾,明细 %s',
        $manifest->trip->id,
        $manifest->trip->truck->plate,
        $manifest->customerName,
        implode('+', $manifest->trip->speciesCodes()),
        $manifest->trip->totalTails(),
        json_encode($manifest->trip->loads(), JSON_UNESCAPED_UNICODE),
    ));
}
foreach ($outcome['blocked'] as $block) {
    line(sprintf('  订单 %s(%s)阻塞:%s', $block['order'], $block['customer'], $block['reason']));
}

section('收尾:各池占用与检疫台账');
line('  注:备用池一号已清空 —— 腾挪过去的 20 尾体弱比例最高,被体弱优先规则率先发出');
foreach ($registry->allTanks() as $tank) {
    $occ = $tank->type === TankType::Quarantine
        ? $registry->quarantineOccupancy($tank->id)
        : $registry->tankOccupancy($tank->id);
    line(sprintf('  %s(%s): %d/%d 尾,水温 %.1f°C', $tank->name, $tank->id, $occ, $tank->capacity, $tank->temperatureC()));
}
line(sprintf('  检疫留痕共 %d 条', count($registry->quarantineRecords())));
line('');
