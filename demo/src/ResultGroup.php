<?php

declare(strict_types=1);

namespace TheKof\Demo;

/**
 * The counted choices of one question, or of one row of a matrix.
 */
final readonly class ResultGroup
{
    /**
     * @param string                                 $label    the text of the row, empty if the question has no rows
     * @param int                                    $answered how many people answered it
     * @param list<array{label: string, count: int}> $choices
     */
    public function __construct(public string $label, public int $answered, public array $choices) {}

    public function percent(int $count): int
    {
        return $this->answered === 0 ? 0 : (int) round(100 * $count / $this->answered);
    }
}
