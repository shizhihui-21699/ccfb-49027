<?php

declare(strict_types=1);

namespace App\Domain\Enum;

enum TankType: string
{
    /** 主暂养池 */
    case Main = 'main';
    /** 备用池(腾挪目的地,需提前调温) */
    case Backup = 'backup';
    /** 检疫池(死鱼/病鱼隔离) */
    case Quarantine = 'quarantine';
}
