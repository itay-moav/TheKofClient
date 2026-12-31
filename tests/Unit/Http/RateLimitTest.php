<?php

declare(strict_types=1);

namespace TheKof\Tests\Unit\Http;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TheKof\Http\RateLimit;

#[CoversClass(RateLimit::class)]
final class RateLimitTest extends TestCase
{
    public function testAllHeaders(): void
    {
        $limit = RateLimit::fromResponse(new Response(200, [
            'X-Ratelimit-App-Global-Day-Limit' => '500',
            'X-Ratelimit-App-Global-Day-Remaining' => '499',
            'X-Ratelimit-App-Global-Day-Reset' => '3600',
            'X-Ratelimit-App-Global-Minute-Limit' => '120',
            'X-Ratelimit-App-Global-Minute-Remaining' => '119',
            'X-Ratelimit-App-Global-Minute-Reset' => '42',
        ]));

        self::assertEquals(new RateLimit(500, 499, 3600, 120, 119, 42), $limit);
    }

    public function testSomeHeaders(): void
    {
        $limit = RateLimit::fromResponse(new Response(200, [
            'x-ratelimit-app-global-day-remaining' => '0',
            'X-Ratelimit-App-Global-Day-Limit' => 'unlimited',
        ]));

        self::assertEquals(new RateLimit(dayRemaining: 0), $limit);
    }

    public function testNoHeaders(): void
    {
        self::assertNull(RateLimit::fromResponse(new Response()));
        self::assertNull(RateLimit::fromResponse(new Response(200, ['X-Ratelimit-App-Global-Day-Limit' => '-1'])));
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('waits')]
    public function testRetryAfter(array $headers, ?int $expected): void
    {
        self::assertSame($expected, RateLimit::retryAfter(new Response(429, $headers)));
    }

    /**
     * @return iterable<string, array{array<string, string>, int|null}>
     */
    public static function waits(): iterable
    {
        $day = ['X-Ratelimit-App-Global-Day-Remaining' => '0', 'X-Ratelimit-App-Global-Day-Reset' => '3600'];
        $minute = ['X-Ratelimit-App-Global-Minute-Remaining' => '0', 'X-Ratelimit-App-Global-Minute-Reset' => '42'];

        yield 'no headers' => [[], null];
        yield 'Retry-After' => [['Retry-After' => '7'], 7];
        yield 'Retry-After wins' => [['Retry-After' => '0'] + $day + $minute, 0];
        yield 'the day is used up' => [$day, 3600];
        yield 'the minute is used up' => [$minute, 42];
        yield 'the day is longer than the minute' => [$minute + $day, 3600];
        yield 'something is left' => [['X-Ratelimit-App-Global-Minute-Remaining' => '1', 'X-Ratelimit-App-Global-Minute-Reset' => '42'], null];
        yield 'used up, but no reset' => [['X-Ratelimit-App-Global-Minute-Remaining' => '0'], null];
        yield 'a date is not read' => [['Retry-After' => 'Wed, 21 Oct 2026 07:28:00 GMT'], null];
    }
}
