<?php

declare(strict_types=1);

namespace TheKof\Model;

enum ResponseStatus: string
{
    case Completed = 'completed';
    case Partial = 'partial';
    case OverQuota = 'overquota';
    case Disqualified = 'disqualified';
}
