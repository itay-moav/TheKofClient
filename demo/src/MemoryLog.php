<?php

declare(strict_types=1);

namespace TheKof\Demo;

use ZimLogger\Handlers\aTextHandler;
use ZimLogger\Severity;

/**
 * A ZimLogger handler that keeps the entries, so that the web demo can show them.
 */
final class MemoryLog extends aTextHandler
{
    /** @var list<string> */
    public private(set) array $entries = [];

    #[\Override]
    protected function prefix(Severity $severity): string
    {
        return date('H:i:s') . " {$severity->name}: ";
    }

    #[\Override]
    protected function write(string $entry): void
    {
        $this->entries[] = rtrim($entry);
    }
}
