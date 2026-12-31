<?php

declare(strict_types=1);

namespace TheKof\Demo;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use TheKof\Demo\Fake\Collector;
use TheKof\Demo\Fake\SampleData;
use TheKof\Demo\Fake\Survey;
use TheKof\Model\CollectorType;

/**
 * The part of the SurveyMonkey API that the demo needs, in memory. It is a PSR-18 client, so the library does not know
 * the difference. It can be serialized: the web demo keeps it in the session.
 */
final class FakeSurveyMonkey implements ClientInterface
{
    private const string BASE_URI = 'https://api.surveymonkey.com/v3';

    /** The limits of a real draft app. */
    private const int DAY_LIMIT = 500;
    private const int MINUTE_LIMIT = 120;

    /** What a list has without the "include" parameter. */
    private const array LIST_FIELDS = ['id', 'title', 'name', 'nickname', 'href'];

    /** @var array<int, Survey> */
    private array $surveys = [];

    /** @var array<string, int> how many requests in this day and in this minute */
    private array $used = [];

    public function __construct()
    {
        foreach (SampleData::surveys() as $survey) {
            $this->surveys[$survey->id] = $survey;
        }
    }

    #[\Override]
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        [$headers, $isAllowed] = $this->countRequest(time());
        [$status, $body] = match (true) {
            !$isAllowed => self::error(429, 1040, 'Rate limit reached', 'Too many requests were made, try again later.'),
            !str_starts_with($request->getHeaderLine('Authorization'), 'Bearer ') => self::error(401, 1010, 'Authorization Error', 'The authorization token was not provided.'),
            default => $this->answer($request),
        };

        return new Response($status, $headers + ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array{int, array<string, mixed>} the status and the body
     */
    private function answer(RequestInterface $request): array
    {
        $path = substr($request->getUri()->getPath(), strlen('/v3'));
        preg_match_all('/\d+/', $path, $ids);
        $id = (int) ($ids[0][0] ?? 0);
        parse_str($request->getUri()->getQuery(), $query);
        $body = json_decode((string) $request->getBody(), true);
        $body = is_array($body) ? $body : [];

        try {
            return match ($request->getMethod() . ' ' . preg_replace('/\d+/', '{id}', $path)) {
                'GET /surveys' => [200, self::page($path, $query, $this->findSurveys($query), 1000)],
                'GET /surveys/{id}' => [200, $this->survey($id)->toArray()],
                'PATCH /surveys/{id}' => $this->updateSurvey($this->survey($id), $body),
                'GET /surveys/{id}/details' => [200, $this->survey($id)->details()],
                'GET /surveys/{id}/collectors' => [200, self::page($path, $query, self::collectorsOf($this->survey($id)), 1000)],
                'POST /surveys/{id}/collectors' => self::createCollector($this->survey($id), $body),
                'GET /surveys/{id}/responses/bulk' => [200, self::responses($path, $query, $this->survey($id))],
                'GET /surveys/{id}/responses/{id}/details' => [200, $this->survey($id)->response((int) ($ids[0][1] ?? 0)) ?? throw new \OutOfBoundsException()],
                'GET /collectors/{id}' => [200, self::collectorToArray($this->surveyOfCollector($id), $id)],
                'GET /collectors/{id}/responses/bulk' => [200, self::responses($path, $query, $this->surveyOfCollector($id), $id)],
                default => throw new \OutOfBoundsException(),
            };
        } catch (\OutOfBoundsException) {
            return self::error(404, 1020, 'Resource Not Found', "There was an error retrieving the requested resource.");
        }
    }

    /**
     * @return array{array<string, string>, bool} the headers, and false if there were too many requests
     */
    private function countRequest(int $now): array
    {
        $day = 'day ' . intdiv($now, 86400);
        $minute = 'minute ' . intdiv($now, 60);
        // Only the counters of now are kept.
        $usedToday = ($this->used[$day] ?? 0) + 1;
        $usedThisMinute = ($this->used[$minute] ?? 0) + 1;
        $this->used = [$day => $usedToday, $minute => $usedThisMinute];

        return [[
            'X-Ratelimit-App-Global-Day-Limit' => (string) self::DAY_LIMIT,
            'X-Ratelimit-App-Global-Day-Remaining' => (string) max(0, self::DAY_LIMIT - $usedToday),
            'X-Ratelimit-App-Global-Day-Reset' => (string) (86400 - $now % 86400),
            'X-Ratelimit-App-Global-Minute-Limit' => (string) self::MINUTE_LIMIT,
            'X-Ratelimit-App-Global-Minute-Remaining' => (string) max(0, self::MINUTE_LIMIT - $usedThisMinute),
            'X-Ratelimit-App-Global-Minute-Reset' => (string) (60 - $now % 60),
        ], $usedToday <= self::DAY_LIMIT && $usedThisMinute <= self::MINUTE_LIMIT];
    }

    private function survey(int $id): Survey
    {
        return $this->surveys[$id] ?? throw new \OutOfBoundsException();
    }

    private function surveyOfCollector(int $collectorId): Survey
    {
        return array_find($this->surveys, static fn(Survey $survey): bool => isset($survey->collectors[$collectorId])) ?? throw new \OutOfBoundsException();
    }

    /**
     * @param array<array-key, mixed> $query
     *
     * @return list<array<string, mixed>>
     */
    private function findSurveys(array $query): array
    {
        $title = self::text($query, 'title');
        $surveys = array_filter($this->surveys, static fn(Survey $survey): bool => $title === '' || mb_stripos($survey->title, $title) !== false);

        $field = self::text($query, 'sort_by');
        $ascending = self::text($query, 'sort_order') === 'ASC' ? 1 : -1;
        usort($surveys, static fn(Survey $a, Survey $b): int => $ascending * match ($field) {
            'title' => strnatcasecmp($a->title, $b->title),
            'num_responses' => $a->responseCount <=> $b->responseCount,
            default => $a->modifiedAt <=> $b->modifiedAt,
        });

        return array_map(static fn(Survey $survey): array => $survey->toArray(), $surveys);
    }

    /**
     * @param array<array-key, mixed> $changes
     *
     * @return array{int, array<string, mixed>}
     */
    private function updateSurvey(Survey $survey, array $changes): array
    {
        $survey->title = self::text($changes, 'title', $survey->title);
        $survey->nickname = self::text($changes, 'nickname', $survey->nickname);
        if (is_array($changes['custom_variables'] ?? null)) {
            $survey->customVariables = array_filter($changes['custom_variables'], is_string(...));
        }
        $survey->modifiedAt = self::now();

        return [200, $survey->toArray()];
    }

    /**
     * @param array<array-key, mixed> $fields
     *
     * @return array{int, array<string, mixed>}
     */
    private static function createCollector(Survey $survey, array $fields): array
    {
        $type = CollectorType::tryFrom(self::text($fields, 'type'));
        if ($type === null) {
            return self::error(400, 1002, 'Invalid Body', 'The body provided was not a valid collector: "type" is missing or unknown.');
        }
        $collector = $survey->addCollector(self::text($fields, 'name', 'New collector'), $type, self::now());

        return [201, $collector->toArray(0)];
    }

    /**
     * @return list<array<string, mixed>> the newest first
     */
    private static function collectorsOf(Survey $survey): array
    {
        return array_map(static fn(Collector $collector): array => self::collectorToArray($survey, $collector->id), array_reverse(array_values($survey->collectors)));
    }

    /**
     * @return array<string, mixed>
     */
    private static function collectorToArray(Survey $survey, int $id): array
    {
        $collector = $survey->collectors[$id] ?? throw new \OutOfBoundsException();

        return $collector->toArray(count($survey->responseIds($id)));
    }

    /**
     * @param array<array-key, mixed> $query
     *
     * @return array<string, mixed>
     */
    private static function responses(string $path, array $query, Survey $survey, ?int $collectorId = null): array
    {
        $ids = $survey->responseIds($collectorId);
        if (self::text($query, 'sort_order') === 'ASC') {
            $ids = array_reverse($ids);
        }
        $page = self::page($path, $query, $ids, 100);
        $page['data'] = array_map(static fn(mixed $id): ?array => is_int($id) ? $survey->response($id) : null, $page['data']);

        return $page;
    }

    /**
     * @param array<array-key, mixed>        $query
     * @param list<array<string, mixed>|int> $items
     *
     * @return array{data: list<mixed>, page: int, per_page: int, total: int, links: array<string, string>}
     */
    private static function page(string $path, array $query, array $items, int $maxPerPage): array
    {
        $number = max(1, (int) self::text($query, 'page'));
        $perPage = max(1, min($maxPerPage, (int) self::text($query, 'per_page', '50')));
        $last = max(1, (int) ceil(count($items) / $perPage));
        $fields = [...self::LIST_FIELDS, ...explode(',', self::text($query, 'include'))];

        $links = array_filter(
            ['self' => $number, 'prev' => $number - 1, 'next' => $number + 1, 'first' => 1, 'last' => $last],
            static fn(int $page): bool => $page >= 1 && $page <= $last,
        );

        return [
            'data' => array_map(
                static fn(array|int $item): array|int => is_int($item) ? $item : array_intersect_key($item, array_flip($fields)),
                array_slice($items, ($number - 1) * $perPage, $perPage),
            ),
            'page' => $number,
            'per_page' => $perPage,
            'total' => count($items),
            'links' => array_map(
                static fn(int $page): string => self::BASE_URI . $path . '?' . http_build_query(['page' => $page, 'per_page' => $perPage] + $query),
                $links,
            ),
        ];
    }

    /**
     * @return array{int, array<string, mixed>}
     */
    private static function error(int $status, int $id, string $name, string $message): array
    {
        return [$status, ['error' => [
            'id' => (string) $id,
            'name' => $name,
            'message' => $message,
            'docs' => 'https://api.surveymonkey.com/v3/docs#error-codes',
            'http_status_code' => $status,
        ]]];
    }

    /**
     * @param array<array-key, mixed> $values
     */
    private static function text(array $values, string $name, string $default = ''): string
    {
        $value = $values[$name] ?? null;

        return is_string($value) ? $value : $default;
    }

    private static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
