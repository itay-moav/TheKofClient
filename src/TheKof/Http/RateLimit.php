<?php

declare(strict_types=1);

namespace TheKof\Http;

use Psr\Http\Message\ResponseInterface;

/**
 * What is left of the quota of your app, from the headers of a response. The resets are in seconds.
 */
final readonly class RateLimit
{
    private const string HEADER = 'X-Ratelimit-App-Global-';

    public function __construct(
        public ?int $dayLimit = null,
        public ?int $dayRemaining = null,
        public ?int $dayReset = null,
        public ?int $minuteLimit = null,
        public ?int $minuteRemaining = null,
        public ?int $minuteReset = null,
    ) {}

    /**
     * @return self|null null if the response has none of the headers
     */
    public static function fromResponse(ResponseInterface $response): ?self
    {
        $values = array_map(
            static fn(string $name): ?int => self::seconds($response, self::HEADER . $name),
            ['Day-Limit', 'Day-Remaining', 'Day-Reset', 'Minute-Limit', 'Minute-Remaining', 'Minute-Reset'],
        );

        return array_filter($values, is_int(...)) === [] ? null : new self(...$values);
    }

    /**
     * How long to wait before the next request can work, null if the headers do not tell.
     */
    public static function retryAfter(ResponseInterface $response): ?int
    {
        $limit = self::fromResponse($response) ?? new self();

        return self::seconds($response, 'Retry-After') ?? match (0) {
            $limit->dayRemaining => $limit->dayReset,
            $limit->minuteRemaining => $limit->minuteReset,
            default => null,
        };
    }

    private static function seconds(ResponseInterface $response, string $header): ?int
    {
        $value = $response->getHeaderLine($header);

        return ctype_digit($value) ? (int) $value : null;
    }
}
