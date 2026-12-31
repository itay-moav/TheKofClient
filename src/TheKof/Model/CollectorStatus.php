<?php

declare(strict_types=1);

namespace TheKof\Model;

enum CollectorStatus: string
{
    case Open = 'open';
    case Closed = 'closed';
}
