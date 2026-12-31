<?php

declare(strict_types=1);

namespace TheKof\Tests\Integration;

use GuzzleHttp\Exception\ConnectException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use TheKof\Config;
use TheKof\Exception\ApiException;
use TheKof\Exception\ConnectionException;
use TheKof\Exception\NotFoundException;
use TheKof\Http\Transport;
use TheKof\Json;
use TheKof\Model\Survey;
use TheKof\SurveyMonkey;
use TheKof\Tests\Support\LocalServer;

/**
 * SurveyMonkey::create() with the real Guzzle, against a server on this machine.
 */
#[CoversClass(SurveyMonkey::class)]
#[CoversClass(Transport::class)]
final class GuzzleTest extends TestCase
{
    private static LocalServer $server;

    #[\Override]
    public static function setUpBeforeClass(): void
    {
        self::$server = new LocalServer(__DIR__ . '/server.php');
    }

    #[\Override]
    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
    }

    public function testGet(): void
    {
        $surveyMonkey = self::connect(self::$server->url);

        $survey = $surveyMonkey->survey(1)->get();

        $received = self::received($survey);
        self::assertSame('GET', $received->string('method'));
        self::assertSame('/v3/surveys/1', $received->string('uri'));
        self::assertSame('', $received->string('body'));
        $headers = $received->strings('headers') ?? [];
        self::assertSame('Bearer test-token', $headers['authorization'] ?? null);
        self::assertSame('application/json', $headers['accept'] ?? null);
        self::assertArrayNotHasKey('content-type', $headers);
        self::assertSame(1, $surveyMonkey->requestCount);
        self::assertSame(321, $surveyMonkey->rateLimit?->dayRemaining);
    }

    public function testPost(): void
    {
        $received = self::received(self::connect(self::$server->url)->surveys()->create('Café', ['nickname' => 'a/b']));

        self::assertSame('POST', $received->string('method'));
        self::assertSame('/v3/surveys', $received->string('uri'));
        self::assertSame('{"title":"Café","nickname":"a/b"}', $received->string('body'));
        $headers = $received->strings('headers') ?? [];
        self::assertSame('application/json', $headers['content-type'] ?? null);
        self::assertSame('34', $headers['content-length'] ?? null);
    }

    public function testPatch(): void
    {
        $received = self::received(self::connect(self::$server->url)->survey(1)->update(['title' => 'New']));

        self::assertSame('PATCH', $received->string('method'));
        self::assertSame('{"title":"New"}', $received->string('body'));
    }

    public function testAnErrorOfTheServer(): void
    {
        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessageIsOrContains('404 Resource Not Found [1020]: No such survey. (GET /surveys/404)');

        self::connect(self::$server->url)->survey(404)->get();
    }

    public function testARedirectIsNotFollowed(): void
    {
        $surveyMonkey = self::connect(self::$server->url);

        try {
            $surveyMonkey->survey(302)->get();
            self::fail('The redirect was followed, with the access token');
        } catch (ApiException $e) {
            self::assertSame(302, $e->status);
            self::assertSame(1, $surveyMonkey->requestCount);
        }
    }

    public function testARefusedConnection(): void
    {
        $url = 'http://127.0.0.1:' . LocalServer::freePort();

        try {
            self::connect($url)->surveys()->filter('title', 'jane@example.com')->get();
            self::fail('Something answered');
        } catch (ConnectionException $e) {
            self::assertStringStartsWith('No answer from SurveyMonkey (GET /surveys): ', $e->getMessage());
            self::assertStringContainsString(ConnectException::class, $e->getMessage());
            self::assertStringNotContainsString('test-token', print_r($e, true));
            self::assertStringNotContainsString('jane', (string) $e);
        }
    }

    public function testABodyThatBreaksOffIsAskedForAgain(): void
    {
        $surveyMonkey = SurveyMonkey::create(new Config('test-token', self::$server->url . '/v3', maxRetries: 1, maxRetryDelay: 0));

        try {
            $surveyMonkey->survey(999)->get();
            self::fail('Half a body was accepted');
        } catch (ConnectionException) {
            self::assertSame(2, $surveyMonkey->requestCount);
        }
    }

    public function testTheTimeout(): void
    {
        $start = hrtime(true);
        try {
            self::connect(self::$server->url, 0.2)->survey(408)->get();
            self::fail('There was an answer');
        } catch (ConnectionException) {
            self::assertLessThan(1.5, (hrtime(true) - $start) / 1e9);
        }
    }

    private static function connect(string $url, float $timeout = 5.0): SurveyMonkey
    {
        return SurveyMonkey::create(new Config('test-token', "{$url}/v3", maxRetries: 0), timeout: $timeout);
    }

    private static function received(Survey $survey): Json
    {
        $received = new Json($survey->raw)->object('received');
        self::assertNotNull($received);

        return $received;
    }
}
