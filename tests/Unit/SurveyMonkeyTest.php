<?php

declare(strict_types=1);

namespace TheKof\Tests\Unit;

use GuzzleHttp\Psr7\HttpFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Message\RequestInterface;
use TheKof\Config;
use TheKof\DataCenter;
use TheKof\Exception\InvalidArgumentException;
use TheKof\Http\Transport;
use TheKof\SurveyMonkey;
use TheKof\Tests\Support\KofTestCase;

#[CoversClass(SurveyMonkey::class)]
#[CoversClass(Transport::class)]
final class SurveyMonkeyTest extends KofTestCase
{
    public function testEntryPoints(): void
    {
        $this->http
            ->json(['data' => [['id' => '1', 'title' => 'First']]])
            ->json(['id' => '2', 'title' => 'Second'])
            ->json(['id' => '3', 'name' => 'Link']);

        self::assertSame('First', $this->surveyMonkey->surveys()->first()?->title);
        self::assertSame('Second', $this->surveyMonkey->survey(2)->get()->title);
        self::assertSame('Link', $this->surveyMonkey->collector(3)->get()->name);
        self::assertSame(
            ['/v3/surveys', '/v3/surveys/2', '/v3/collectors/3'],
            array_map(static fn(RequestInterface $request): string => $request->getUri()->getPath(), $this->http->sent),
        );
    }

    public function testNothingIsSentBeforeItIsNeeded(): void
    {
        $paths = [
            $this->surveyMonkey->surveys()->request()->path,
            $this->surveyMonkey->survey(1)->collectors()->request()->path,
            $this->surveyMonkey->collector(1)->responses()->request()->path,
        ];

        self::assertSame(['/surveys', '/surveys/1/collectors', '/collectors/1/responses/bulk'], $paths);
        self::assertSame([], $this->http->sent);
        self::assertSame(0, $this->surveyMonkey->requestCount);
        self::assertNull($this->surveyMonkey->rateLimit);
    }

    public function testBadSurveyId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('[0] is not an id');

        $this->surveyMonkey->survey(0);
    }

    public function testBadCollectorId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('[-5] is not an id');

        $this->surveyMonkey->collector(-5);
    }

    public function testRequestCountAndRateLimit(): void
    {
        $this->http
            ->json([], 503)
            ->json(['id' => '1'], headers: ['X-Ratelimit-App-Global-Day-Remaining' => '498']);

        $this->surveyMonkey->survey(1)->get();

        self::assertSame(2, $this->surveyMonkey->requestCount);
        self::assertSame(498, $this->surveyMonkey->rateLimit?->dayRemaining);
    }

    public function testTwoAccountsShareNothing(): void
    {
        $other = $this->connect(new Config('other-token', DataCenter::Europe));
        $this->http->json(['id' => '1'])->json(['id' => '1'])->json(['id' => '1']);

        $this->surveyMonkey->survey(1)->get();
        $other->survey(1)->get();
        $this->surveyMonkey->survey(1)->get();

        self::assertSame(2, $this->surveyMonkey->requestCount);
        self::assertSame(1, $other->requestCount);
        self::assertSame(
            [
                ['api.surveymonkey.com', 'Bearer test-token'],
                ['api.eu.surveymonkey.com', 'Bearer other-token'],
                ['api.surveymonkey.com', 'Bearer test-token'],
            ],
            array_map(static fn(RequestInterface $request): array => [$request->getUri()->getHost(), $request->getHeaderLine('Authorization')], $this->http->sent),
        );
    }

    public function testByDefaultItReallyWaits(): void
    {
        $factory = new HttpFactory();
        $surveyMonkey = new SurveyMonkey(new Config(self::TOKEN), $this->http, $factory, $factory);
        $this->http->json([], 429, ['Retry-After' => '1'])->json(['id' => '1']);

        $start = hrtime(true);
        $surveyMonkey->survey(1)->get();

        self::assertGreaterThan(0.9, (hrtime(true) - $start) / 1e9);
    }

    public function testCreate(): void
    {
        self::assertSame('https://api.surveymonkey.com/v3/surveys', SurveyMonkey::create(self::TOKEN)->surveys()->request()->url);
        self::assertSame(
            'https://api.surveymonkey.ca/v3/surveys',
            SurveyMonkey::create(new Config(self::TOKEN, DataCenter::Canada))->surveys()->request()->url,
        );
    }

    public function testCreateWithABadToken(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SurveyMonkey::create('');
    }

    public function testADumpHasNoTokenAndNoHttpClient(): void
    {
        $this->http->json(['id' => '1']);
        $survey = $this->surveyMonkey->survey(1)->get();
        $dump = print_r([$this->surveyMonkey, $survey, $this->surveyMonkey->surveys()], true);

        self::assertStringContainsString('[REDACTED]', $dump);
        self::assertStringContainsString('[requestCount] => 1', $dump);
        self::assertStringNotContainsString(self::TOKEN, $dump);
        self::assertStringNotContainsString('FakeHttp', $dump);
    }
}
