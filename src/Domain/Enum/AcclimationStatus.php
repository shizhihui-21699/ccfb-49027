<?php

declare(strict_types=1);

namespace App\Domain\Enum;

enum AcclimationStatus: string
{
    /** 调温进行中 */
    case Pending = 'pending';
    /** 已达到目标温度(含容差) */
    case Ready = 'ready';
    /** 被取消(目标温度变更等) */
    case Cancelled = 'cancelled';
}
