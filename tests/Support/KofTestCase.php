<?php

declare(strict_types=1);

namespace TheKof\Tests\Support;

use GuzzleHttp\Psr7\HttpFactory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use TheKof\Config;
use TheKof\SurveyMonkey;

/**
 * A SurveyMonkey object that talks to a FakeHttp and never really sleeps.
 */
abstract class KofTestCase extends TestCase
{
    protected const string TOKEN = 'test-token';

    protected FakeHttp $http;
    protected SpyLogger $logger;
    protected SurveyMonkey $surveyMonkey;

    /** @var list<int> the seconds of every wait between two attempts */
    protected array $slept = [];

    #[\Override]
    protected function setUp(): void
    {
        $this->http = new FakeHttp();
        $this->logger = new SpyLogger();
        $this->surveyMonkey = $this->connect(new Config(self::TOKEN));
    }

    protected function lastRequest(): RequestInterface
    {
        return array_last($this->http->sent) ?? self::fail('Nothing was sent');
    }

    /**
     * Another account or another config, with the same fake server, logger and clock.
     */
    protected function connect(Config $config): SurveyMonkey
    {
        $factory = new HttpFactory();

        return new SurveyMonkey($config, $this->http, $factory, $factory, $this->logger, function (int $seconds): void {
            $this->slept[] = $seconds;
        });
    }
}
