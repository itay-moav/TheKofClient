<?php

declare(strict_types=1);

namespace TheKof\Tests\Support;

use Psr\Log\AbstractLogger;

final class SpyLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, message: string, context: array<array-key, mixed>}> */
    public private(set) array $records = [];

    /**
     * @param array<array-key, mixed> $context
     */
    #[\Override]
    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
    }

    /**
     * @return list<array{level: mixed, message: string, context: array<array-key, mixed>}>
     */
    public function at(string $level): array
    {
        return array_values(array_filter($this->records, static fn(array $record): bool => $record['level'] === $level));
    }

    /**
     * Everything that was logged, as a handler that writes text would do it.
     */
    public function dump(): string
    {
        return print_r(array_map(
            static fn(array $record): array => [$record['level'], $record['message'], ...array_map(
                static fn(mixed $value): mixed => $value instanceof \Throwable ? (string) $value : $value,
                $record['context'],
            )],
            $this->records,
        ), true);
    }
}
