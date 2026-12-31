<?php

declare(strict_types=1);

namespace TheKof;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use TheKof\Endpoint\CollectorEndpoint;
use TheKof\Endpoint\SurveyEndpoint;
use TheKof\Endpoint\SurveysEndpoint;
use TheKof\Exception\InvalidArgumentException;
use TheKof\Http\RateLimit;
use TheKof\Http\Transport;

/**
 * Start here:
 *
 *     $surveyMonkey = SurveyMonkey::create($accessToken);
 *     foreach ($surveyMonkey->surveys()->each() as $survey) { ... }
 *
 * It holds no global state, so you can use several accounts side by side.
 */
final class SurveyMonkey
{
    /** Requests sent by this object, with the retries. Compare it to your daily quota. */
    public int $requestCount {
        get => $this->transport->requestCount;
    }

    /** What is left of your quota, null before the first response. */
    public ?RateLimit $rateLimit {
        get => $this->transport->rateLimit;
    }

    private readonly Transport $transport;

    /**
     * For your own PSR-18 client. Set its timeout: this library cannot.
     *
     * @param (\Closure(int): void)|null $sleep how to wait between retries, in seconds. The default is sleep()
     */
    public function __construct(
        Config $config,
        ClientInterface $http,
        RequestFactoryInterface $requests,
        StreamFactoryInterface $streams,
        LoggerInterface $logger = new NullLogger(),
        ?\Closure $sleep = null,
    ) {
        $this->transport = new Transport($config, $http, $requests, $streams, $logger, $sleep ?? static function (int $seconds): void {
            sleep(max(0, $seconds));
        });
    }

    /**
     * The short way, with Guzzle.
     *
     * @param Config|string $config  an access token, or a Config to change more than that
     * @param float         $timeout of one attempt, in seconds
     */
    public static function create(
        #[\SensitiveParameter]
        Config|string $config,
        LoggerInterface $logger = new NullLogger(),
        float $timeout = 30.0,
    ): self {
        $factory = new HttpFactory();

        return new self(
            is_string($config) ? new Config($config) : $config,
            new Client(['timeout' => $timeout, 'connect_timeout' => min($timeout, 10.0)]),
            $factory,
            $factory,
            $logger,
        );
    }

    /**
     * All surveys that the account can see.
     */
    public function surveys(): SurveysEndpoint
    {
        return new SurveysEndpoint($this->transport);
    }

    /**
     * One survey, its collectors and its responses. Sends nothing yet.
     *
     * @throws InvalidArgumentException if the id is not positive
     */
    public function survey(int $id): SurveyEndpoint
    {
        return new SurveyEndpoint($this->transport, $id);
    }

    /**
     * One collector and its responses. Sends nothing yet. The collectors of a survey are in survey($id)->collectors().
     *
     * @throws InvalidArgumentException if the id is not positive
     */
    public function collector(int $id): CollectorEndpoint
    {
        return new CollectorEndpoint($this->transport, $id);
    }
}
