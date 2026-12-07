# 活鱼暂养调度服务

面向水产批发市场凌晨进货高峰的活鱼暂养调度领域服务,纯 PHP 8.1+ 实现,
**零运行时依赖**(不需要框架、数据库扩展),仓储为进程内实现,可整体替换为 MySQL/Redis 版本。

## 业务规则与代码映射

| # | 业务规则 | 落地位置 | 硬约束方式 |
|---|---------|---------|-----------|
| 1 | 混养同池按**最耗氧**鱼种定换水频率 | `Domain/Service/WaterChangePolicy.php` | 动态取池内批次最大耗氧速率,查档位表得换水间隔;高耗氧鱼离场后频率自动回落 |
| 2 | 满员腾挪备用池,水温须**提前调到相近** | `Application/AcclimationService.php`、`RelocationService.php` | 调温任务带速率与 ETA;未进入容差 ±1°C 时 `RelocationService` 直接抛 `TemperatureNotReadyException`,池长也无法绕过 |
| 3 | 死鱼**立刻隔离**检疫池防传染 | `Application/MortalityService.php` | 同步完成批次核销 + 检疫容量校验 + 留痕;检疫池不足抛 `QuarantineCapacityException`,禁止静默丢鱼 |
| 4 | 老客户**先到先得**,体弱鱼优先出货防耗死 | `Application/OutboundPlanner.php`、`MarketRegistry::batchesOfSpeciesWeakFirst()` | 订单按到单时刻严格排序,缺货点阻塞整条队列;扣库存按体弱占比降序、批次内先弱后壮 |
| 5 | 运输车一次**最多两个鱼种** | `Domain/Trip.php`、`OutboundPlanner.php` | `Trip::canAccept()` 硬卡 distinct 鱼种数 ≤ 2 与单车容量,超限自动开新车次 |
| 6 | 高峰腾挪顺序**池长拍板** | `RelocationPlanner.php`(建议) + `RelocationService.php`(执行) + `Dto/RelocationOrder.php` | 规划器只产出带温度就绪标记的 `RelocationProposal`,不修改任何状态;只有池长下达的 `RelocationOrder` 才会被执行,指令数组顺序即执行顺序 |

## 目录结构

```
src/
├── Domain/
│   ├── Enum/                  # TankType、AcclimationStatus
│   ├── Exception/             # 领域异常(温度未就绪/池满/检疫溢出/非法腾挪)
│   ├── Species.php            # 鱼种(含耗氧速率)
│   ├── FishBatch.php          # 鱼批次(健壮/体弱尾数,体弱优先取出)
│   ├── Tank.php               # 暂养池(主池/备用池/检疫池)
│   ├── AcclimationTask.php    # 备用池调温任务(速率、ETA、就绪态)
│   ├── QuarantineRecord.php   # 检疫留痕
│   ├── Order.php / OrderLine.php
│   ├── Truck.php / Trip.php   # 两鱼种分隔硬约束
│   └── Service/WaterChangePolicy.php
├── Application/
│   ├── SchedulingService.php  # 对外门面(CLI/HTTP 只依赖它)
│   ├── IntakeService.php      # 进货入池
│   ├── AcclimationService.php # 调温任务与时钟推进
│   ├── RelocationPlanner.php  # 腾挪建议(不执行)
│   ├── RelocationService.php  # 腾挪执行(只认池长指令)
│   ├── MortalityService.php   # 死鱼隔离
│   ├── OutboundPlanner.php    # FCFS + 体弱优先 + 拆车次
│   ├── WaterChangeBoard.php   # 换水看板
│   └── Dto/                   # RelocationProposal / RelocationOrder / TripManifest
├── Infrastructure/MarketRegistry.php  # 进程内仓储(替换点)
└── Support/Clock.php          # 时钟接口(生产用 SystemClock,演示用 SimulationClock)
tests/                         # 零依赖测试框架 + 21 个用例
demo/peak_hour_demo.php        # 凌晨 02:00~03:10 高峰全流程演示
```

## 运行

```bash
composer dump-autoload
php tests/run.php              # 21 个用例,覆盖六条规则
php demo/peak_hour_demo.php    # 端到端场景演示
```

## 关键设计取舍

- **建议与执行分离**:规则 6 要求人保留决策权,因此规划器返回的是只读 DTO 且不触碰状态;
  所有硬约束(温度、容量、池类型、存量)集中在执行服务,人可以改顺序、换池子,但不能违反物理规则。
- **时钟抽象**:调温 ETA、订单排队、换水时刻都依赖 `Clock` 接口,
  演示与测试用 `SimulationClock` 拨时间,生产环境换 `SystemClock` 即可。
- **缺货即阻塞而非跳过**:FCFS 下如果允许跳过缺货订单,后到客户实质插队;
  因此 `OutboundPlanner` 在第一个无法满足的订单处停止并返回 `blocked` 列表。
- **检疫池独立台账**:检疫池里没有活鱼批次,占用来自 `QuarantineRecord` 汇总,
  与活鱼批次体系完全隔离,避免死鱼重新进入库存口径。
