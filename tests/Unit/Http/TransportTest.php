<?php

declare(strict_types=1);

namespace TheKof\Tests\Unit\Http;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use TheKof\Config;
use TheKof\Exception\ApiException;
use TheKof\Exception\ConnectionException;
use TheKof\Exception\InvalidArgumentException;
use TheKof\Exception\InvalidResponseException;
use TheKof\Exception\RateLimitException;
use TheKof\Exception\ServerException;
use TheKof\Exception\TheKofException;
use TheKof\Http\ApiRequest;
use TheKof\Http\Method;
use TheKof\Http\Transport;
use TheKof\Tests\Support\KofTestCase;

#[CoversClass(Transport::class)]
final class TransportTest extends KofTestCase
{
    public function testAGetRequest(): void
    {
        $this->http->json(['a' => 1]);

        $result = $this->transport()->send(self::request(query: ['page' => 2]));

        self::assertEquals((object) ['a' => 1], $result);
        $sent = $this->lastRequest();
        self::assertSame('GET', $sent->getMethod());
        self::assertSame('https://api.surveymonkey.com/v3/surveys?page=2', (string) $sent->getUri());
        self::assertSame('Bearer test-token', $sent->getHeaderLine('Authorization'));
        self::assertSame('application/json', $sent->getHeaderLine('Accept'));
        self::assertFalse($sent->hasHeader('Content-Type'));
        self::assertSame('', (string) $sent->getBody());
    }

    public function testARequestWithABody(): void
    {
        $this->http->json(['id' => '1'], 201);

        $this->transport()->send(self::request(Method::Post, ['title' => 'New']));

        $sent = $this->lastRequest();
        self::assertSame('POST', $sent->getMethod());
        self::assertSame('application/json', $sent->getHeaderLine('Content-Type'));
        self::assertSame('{"title":"New"}', (string) $sent->getBody());
    }

    public function testABadBodyIsNotSent(): void
    {
        $transport = $this->transport();

        try {
            $transport->send(self::request(Method::Post, ['title' => "\xFF"]));
            self::fail('Broken UTF-8 was sent');
        } catch (InvalidArgumentException) {
            self::assertSame([], $this->http->sent);
            self::assertSame(0, $transport->requestCount);
        }
    }

    #[DataProvider('retried')]
    public function testRetried(Method $method, ResponseInterface|\Throwable $failure): void
    {
        $this->http->queue($failure)->json(['ok' => true]);
        $transport = $this->transport();

        self::assertEquals((object) ['ok' => true], $transport->send(self::request($method, $method === Method::Get ? null : ['title' => 'New'])));
        self::assertSame(2, $transport->requestCount);
        self::assertSame([1], $this->slept);
        $body = $method === Method::Get ? '' : '{"title":"New"}';
        self::assertSame([$body, $body], array_map(static fn(RequestInterface $sent): string => (string) $sent->getBody(), $this->http->sent));
    }

    /**
     * @return iterable<string, array{Method, ResponseInterface|\Throwable}>
     */
    public static function retried(): iterable
    {
        yield 'GET 429' => [Method::Get, new Response(429)];
        yield 'POST 429' => [Method::Post, new Response(429)];
        yield 'PATCH 429' => [Method::Patch, new Response(429)];
        yield 'GET 500' => [Method::Get, new Response(500)];
        yield 'GET 502 with HTML' => [Method::Get, new Response(502, [], '<html>Bad gateway</html>')];
        yield 'GET 503' => [Method::Get, new Response(503)];
        yield 'GET 504' => [Method::Get, new Response(504)];
        yield 'GET, no connection' => [Method::Get, self::connectionError()];
        yield 'GET, any other client error' => [Method::Get, self::clientError()];
        yield 'GET, the body breaks off' => [Method::Get, self::brokenBody()];
        yield 'GET, the body breaks off in Guzzle' => [Method::Get, new RequestException('cURL error 18', new Request('GET', 'https://example.com'))];
    }

    /**
     * @param class-string<TheKofException> $class
     */
    #[DataProvider('notRetried')]
    public function testNotRetried(Method $method, ResponseInterface|\Throwable $failure, string $class): void
    {
        $this->http->queue($failure);

        $error = $this->failure($this->transport(), self::request($method));

        self::assertSame($class, $error::class);
        self::assertCount(1, $this->http->sent);
        self::assertSame([], $this->slept);
    }

    /**
     * @return iterable<string, array{Method, ResponseInterface|\Throwable, class-string<TheKofException>}>
     */
    public static function notRetried(): iterable
    {
        foreach ([Method::Post, Method::Patch] as $method) {
            yield "{$method->value} 500" => [$method, new Response(500), ServerException::class];
            yield "{$method->value} 503" => [$method, new Response(503), ServerException::class];
            yield "{$method->value}, no connection" => [$method, self::connectionError(), ConnectionException::class];
            yield "{$method->value}, the body breaks off" => [$method, self::brokenBody(), ConnectionException::class];
        }
        yield 'GET 400' => [Method::Get, new Response(400), ApiException::class];
        yield 'GET 501' => [Method::Get, new Response(501), ServerException::class];
        yield 'GET, not JSON' => [Method::Get, new Response(200, [], '<html>'), InvalidResponseException::class];
    }

    #[DataProvider('notObjects')]
    public function testAnAnswerThatIsNotAnObject(string $body): void
    {
        $this->http->queue(new Response(200, [], $body));

        $this->expectException(InvalidResponseException::class);
        $this->expectExceptionMessageIsOrContains('SurveyMonkey answered GET /surveys with 200 and ' . strlen($body) . ' bytes that are not a JSON object');

        $this->transport()->send(self::request());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notObjects(): iterable
    {
        yield 'empty' => [''];
        yield 'HTML' => ['<html>'];
        yield 'a list' => ['[1]'];
        yield 'cut off' => ['{"data":['];
    }

    public function testAConnectionExceptionNamesTheCause(): void
    {
        $this->http->queue(self::connectionError());

        $error = $this->failure($this->transport(maxRetries: 0), self::request());

        self::assertStringStartsWith('No answer from SurveyMonkey (GET /surveys): connection refused [', $error->getMessage());
    }

    /**
     * An error tracker may dump the exception with its trace and the arguments in it.
     */
    #[DataProvider('failuresToDump')]
    public function testTheTokenIsNotInADumpOfTheException(ResponseInterface|\Throwable $failure): void
    {
        $this->http->queue($failure);

        $error = $this->failure($this->transport(maxRetries: 0), self::request());

        $ownFrames = array_filter(
            $error->getTrace(),
            static fn(array $frame): bool => str_starts_with($frame['class'] ?? '', 'TheKof\\Http') || str_starts_with($frame['class'] ?? '', 'TheKof\\Exception'),
        );
        self::assertNotSame([], $ownFrames);
        self::assertStringNotContainsString(self::TOKEN, print_r($ownFrames, true));
        self::assertNull($error->getPrevious());
    }

    /**
     * @return iterable<string, array{ResponseInterface|\Throwable}>
     */
    public static function failuresToDump(): iterable
    {
        yield 'an error of SurveyMonkey' => [new Response(404)];
        yield 'no connection' => [new RequestException('refused', new Request('GET', 'https://example.com', ['Authorization' => 'Bearer ' . self::TOKEN]))];
    }

    public function testNoRetriesIfTheyAreOff(): void
    {
        $this->http->queue(new Response(429, ['Retry-After' => '1']));

        $this->failure($this->transport(maxRetries: 0), self::request());

        self::assertCount(1, $this->http->sent);
        self::assertSame([], $this->slept);
    }

    public function testItGivesUpAfterMaxRetries(): void
    {
        $this->http->queue(new Response(500), new Response(502), new Response(503));
        $transport = $this->transport(maxRetries: 2);

        $error = $this->failure($transport, self::request());

        self::assertSame(503, $error->getCode());
        self::assertSame(3, $transport->requestCount);
        self::assertSame([1, 2], $this->slept);
    }

    public function testEveryDelayIsTwiceTheOneBefore(): void
    {
        $this->http->queue(...array_fill(0, 6, new Response(503)));

        $this->failure($this->transport(maxRetries: 5, maxRetryDelay: 10), self::request());

        self::assertSame([1, 2, 4, 8, 10], $this->slept);
    }

    public function testManyRetriesDoNotOverflowTheDelay(): void
    {
        $this->http->queue(...array_fill(0, 71, new Response(503)));

        $this->failure($this->transport(maxRetries: 70, maxRetryDelay: 3), self::request());

        self::assertSame([1, 2, ...array_fill(0, 68, 3)], $this->slept);
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('serverDelays')]
    public function testItWaitsAsLongAsSurveyMonkeyAsks(array $headers, int $seconds): void
    {
        $this->http->json([], 429, $headers)->json([]);

        $this->transport(maxRetryDelay: 10)->send(self::request());

        self::assertSame([$seconds], $this->slept);
    }

    /**
     * @return iterable<string, array{array<string, string>, int}>
     */
    public static function serverDelays(): iterable
    {
        yield 'Retry-After' => [['Retry-After' => '7'], 7];
        yield 'exactly the limit' => [['Retry-After' => '10'], 10];
        yield 'at once' => [['Retry-After' => '0'], 0];
        yield 'the minute is used up' => [
            ['X-Ratelimit-App-Global-Minute-Remaining' => '0', 'X-Ratelimit-App-Global-Minute-Reset' => '9'],
            9,
        ];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('longDelays')]
    public function testALongWaitFailsAtOnce(array $headers, int $retryAfter): void
    {
        $this->http->json([], 429, $headers);

        $error = $this->failure($this->transport(maxRetryDelay: 10), self::request());

        self::assertInstanceOf(RateLimitException::class, $error);
        self::assertSame($retryAfter, $error->retryAfter);
        self::assertCount(1, $this->http->sent);
        self::assertSame([], $this->slept);
    }

    /**
     * @return iterable<string, array{array<string, string>, int}>
     */
    public static function longDelays(): iterable
    {
        yield 'Retry-After' => [['Retry-After' => '11'], 11];
        yield 'the day is used up' => [
            ['X-Ratelimit-App-Global-Day-Remaining' => '0', 'X-Ratelimit-App-Global-Day-Reset' => '40000'],
            40000,
        ];
    }

    public function testRateLimitIsFromTheLastResponseThatHadIt(): void
    {
        $transport = $this->transport();
        $seen = [$transport->rateLimit?->dayRemaining];

        $this->http->json([], headers: ['X-Ratelimit-App-Global-Day-Remaining' => '9']);
        $transport->send(self::request());
        $seen[] = $transport->rateLimit?->dayRemaining;

        $this->http->json([]);
        $transport->send(self::request());
        $seen[] = $transport->rateLimit?->dayRemaining;

        $this->http->json([], 404, ['X-Ratelimit-App-Global-Day-Remaining' => '7']);
        $this->failure($transport, self::request());
        $seen[] = $transport->rateLimit?->dayRemaining;

        self::assertSame([null, 9, 9, 7], $seen);
    }

    public function testEveryAttemptIsLogged(): void
    {
        $this->http->json([], 503)->json([]);

        $this->transport()->send(self::request());

        $attempt = ['level' => 'debug', 'message' => 'SurveyMonkey {method} {path}', 'context' => ['method' => 'GET', 'path' => '/surveys']];
        self::assertSame(['debug', 'warning', 'debug'], array_column($this->logger->records, 'level'));
        self::assertSame([$attempt, $attempt], $this->logger->at('debug'));
    }

    public function testAFailureIsLoggedWithItsReason(): void
    {
        $this->http->json([], 503)->json([], 404);

        $error = $this->failure($this->transport(), self::request());

        $contexts = array_column($this->logger->at('warning'), 'context');
        self::assertSame([1, null], array_column($contexts, 'retry_in_seconds'));
        self::assertSame(
            ['503 Service Unavailable: no details (GET /surveys)', '404 Not Found: no details (GET /surveys)'],
            array_column($contexts, 'reason'),
        );
        self::assertSame($error, array_last(array_column($contexts, 'exception')));
    }

    public function testNoTokenAndNoQueryInLogsAndExceptions(): void
    {
        $this->http->json([], 503)->json(['error' => ['message' => 'Bad']], 400);
        $request = self::request(query: ['email' => 'jane@example.com']);

        $error = $this->failure($this->transport(), $request);

        foreach ([$this->logger->dump(), (string) $error] as $text) {
            self::assertStringNotContainsString(self::TOKEN, $text);
            self::assertStringNotContainsString('jane', $text);
        }
        self::assertStringNotContainsString(self::TOKEN, print_r($request, true) . $request);
    }

    public function testADumpHasNoTokenAndNoHttpClient(): void
    {
        $this->http->json([]);
        $transport = $this->transport();
        $transport->send(self::request());

        $dump = print_r($transport, true);

        self::assertStringContainsString('[requestCount] => 1', $dump);
        self::assertStringNotContainsString(self::TOKEN, $dump);
        self::assertStringNotContainsString('FakeHttp', $dump);
    }

    private function transport(int $maxRetries = 2, int $maxRetryDelay = 10): Transport
    {
        $factory = new HttpFactory();
        $config = new Config(self::TOKEN, maxRetries: $maxRetries, maxRetryDelay: $maxRetryDelay);

        return new Transport($config, $this->http, $factory, $factory, $this->logger, function (int $seconds): void {
            $this->slept[] = $seconds;
        });
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, int|string> $query
     */
    private static function request(Method $method = Method::Get, ?array $body = null, array $query = []): ApiRequest
    {
        return new ApiRequest('https://api.surveymonkey.com/v3', '/surveys', $method, $query, $body);
    }

    private function failure(Transport $transport, ApiRequest $request): TheKofException
    {
        try {
            $transport->send($request);
        } catch (TheKofException $e) {
            return $e;
        }
        self::fail('The request did not fail');
    }

    private static function connectionError(): ConnectException
    {
        return new ConnectException('connection refused', new Request('GET', 'https://example.com'));
    }

    private static function clientError(): ClientExceptionInterface
    {
        return new class ('broken') extends \Exception implements ClientExceptionInterface {};
    }

    private static function brokenBody(): ResponseInterface
    {
        $body = FnStream::decorate(Utils::streamFor('{'), ['__toString' => static fn(): string => throw new \RuntimeException('connection reset')]);

        return new Response(200, [], $body);
    }
}
