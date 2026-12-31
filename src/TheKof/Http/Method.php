<?php

declare(strict_types=1);

namespace TheKof\Http;

enum Method: string
{
    case Get = 'GET';
    case Post = 'POST';
    case Patch = 'PATCH';
}
