<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\Dto\RelocationProposal;
use App\Domain\Enum\TankType;
use App\Infrastructure\MarketRegistry;

/**
 * 腾挪规划器:高峰期"建议怎么腾",但不替池长拍板。
 *
 * 建议排序的确定化规则(只作参考,池长可完全不采纳):
 *  1. 优先处理已满或溢出风险最高的主池(占用率降序);
 *  2. 目标备用池优先选温度已就绪的;
 *  3. 同样就绪的备用池选剩余容量更大的,减少二次腾挪。
 *
 * 每条建议都带 temperatureReady 与预计就绪分钟数,
 * 没调好温度的池子会被显式标红,而不是静默放行。
 */
final class RelocationPlanner
{
    public function __construct(
        private readonly MarketRegistry $registry,
        private readonly AcclimationService $acclimationService,
    ) {
    }

    /**
     * @return RelocationProposal[]
     */
    public function plan(): array
    {
        $mainTanks = array_filter(
            $this->registry->allTanks(),
            static fn ($t): bool => $t->type === TankType::Main,
        );
        $backupTanks = array_filter(
            $this->registry->allTanks(),
            static fn ($t): bool => $t->type === TankType::Backup,
        );

        // 主池按占用率降序,越挤的越先出现在建议里。
        usort($mainTanks, function ($a, $b): int {
            $occA = $this->registry->tankOccupancy($a->id) / $a->capacity;
            $occB = $this->registry->tankOccupancy($b->id) / $b->capacity;
            return $occB <=> $occA;
        });

        $proposals = [];
        foreach ($mainTanks as $main) {
            $occupied = $this->registry->tankOccupancy($main->id);
            $freeSpace = $main->capacity - $occupied;
            // 只给"满员或接近满员(>=90%)"的主池出建议。
            if ($occupied === 0 || $occupied / $main->capacity < 0.9) {
                continue;
            }

            $candidates = [];
            foreach ($backupTanks as $backup) {
                $backupFree = $backup->capacity - $this->registry->tankOccupancy($backup->id);
                if ($backupFree === 0) {
                    continue;
                }
                $ready = $this->acclimationService->isTankReadyFor($backup->id, $main->id);
                $task = $this->registry->latestPendingAcclimation($backup->id);
                $eta = $task?->estimatedRemainingMinutes($backup->temperatureC());

                $candidates[] = [
                    'tank' => $backup,
                    'free' => $backupFree,
                    'ready' => $ready,
                    'eta' => $ready ? null : $eta,
                ];
            }

            if ($candidates === []) {
                continue;
            }

            // 已就绪优先;同为就绪按剩余容量降序;未就绪按 ETA 升序。
            usort($candidates, static function (array $x, array $y): int {
                return [$y['ready'], $y['free'], $x['eta'] ?? PHP_INT_MAX]
                    <=> [$x['ready'], $x['free'], $y['eta'] ?? PHP_INT_MAX];
            });

            $best = $candidates[0];
            $tails = min($occupied, (int) ceil($main->capacity * 0.2), $best['free']);
            if ($tails <= 0) {
                continue;
            }

            $proposals[] = new RelocationProposal(
                sourceTankId: $main->id,
                backupTankId: $best['tank']->id,
                tailsToMove: $tails,
                temperatureReady: $best['ready'],
                estimatedReadyInMinutes: $best['eta'],
                reason: sprintf(
                    '主池 %s 占用率 %.0f%%,%s;建议腾挪 %d 尾至备用池 %s',
                    $main->name,
                    $occupied / $main->capacity * 100,
                    $best['ready'] ? '目标水温已就绪' : '目标水温未就绪,请等待调温',
                    $tails,
                    $best['tank']->name,
                ),
            );
        }

        return $proposals;
    }
}
