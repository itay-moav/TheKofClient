<?php

declare(strict_types=1);

namespace TheKof\Demo;

use Psr\Log\AbstractLogger;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LogLevel;
use ZimLogger\Handlers\aLogHandler;
use ZimLogger\Severity;

/**
 * Sends PSR-3 log entries to ZimLogger. Copy it to your project if you use both.
 */
final class ZimLoggerAdapter extends AbstractLogger
{
    public function __construct(private readonly aLogHandler $zim) {}

    /**
     * @param array<array-key, mixed> $context
     */
    #[\Override]
    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        $severity = match ($level) {
            LogLevel::EMERGENCY, LogLevel::ALERT, LogLevel::CRITICAL => Severity::Fatal,
            LogLevel::ERROR => Severity::Error,
            LogLevel::WARNING => Severity::Warning,
            LogLevel::NOTICE, LogLevel::INFO => Severity::Info,
            LogLevel::DEBUG => Severity::Debug,
            default => throw new InvalidArgumentException('Unknown log level: ' . (is_string($level) ? $level : get_debug_type($level))),
        };
        if (!$this->zim->logs($severity)) {
            return;
        }

        $text = self::interpolate((string) $message, $context);
        match ($severity) {
            Severity::Fatal => $this->zim->fatal($text, false),
            Severity::Error => $this->zim->error($text, false),
            Severity::Warning => $this->zim->warning($text, false),
            Severity::Info => $this->zim->info($text, false),
            Severity::Debug => $this->zim->debug($text),
        };
    }

    /**
     * @param array<array-key, mixed> $context
     */
    private static function interpolate(string $message, array $context): string
    {
        $replace = [];
        foreach ($context as $name => $value) {
            $replace['{' . $name . '}'] = match (true) {
                is_bool($value) => $value ? 'true' : 'false',
                $value === null => 'null',
                is_scalar($value), $value instanceof \Stringable => (string) $value,
                $value instanceof \DateTimeInterface => $value->format(DATE_ATOM),
                default => '[' . get_debug_type($value) . ']',
            };
        }

        // One entry is one line, also if a value has line breaks.
        return str_replace(["\r", "\n"], ' ', strtr($message, $replace));
    }
}
