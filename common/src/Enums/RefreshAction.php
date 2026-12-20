<?php

declare(strict_types=1);

namespace FansApi\Common\Enums;

enum RefreshAction: string
{
    case Done = 'done';
    case Release = 'release';
    case Retry = 'retry';
    case Fail = 'fail';
}
