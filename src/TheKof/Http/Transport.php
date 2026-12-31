<?php

declare(strict_types=1);

namespace TheKof\Http;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use TheKof\Config;
use TheKof\Exception\ApiException;
use TheKof\Exception\ConnectionException;
use TheKof\Exception\InvalidArgumentException;
use TheKof\Exception\InvalidResponseException;
use TheKof\Exception\TheKofException;

/**
 * Sends requests, repeats the ones that failed for a passing reason, and turns every failure into a TheKofException.
 *
 * @internal
 */
final class Transport
{
    /** Every attempt counts, a retry too: SurveyMonkey counts them the same way. */
    public private(set) int $requestCount = 0;

    /** From the last response that had it. */
    public private(set) ?RateLimit $rateLimit = null;

    /**
     * @param \Closure(int): void $sleep waits this many seconds
     */
    public function __construct(
        public readonly Config $config,
        private readonly ClientInterface $http,
        private readonly RequestFactoryInterface $requests,
        private readonly StreamFactoryInterface $streams,
        private readonly LoggerInterface $logger,
        private readonly \Closure $sleep,
    ) {}

    /**
     * Models hold a Transport. Without this, dumping one also dumps the whole HTTP client.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['config' => $this->config, 'requestCount' => $this->requestCount, 'rateLimit' => $this->rateLimit];
    }

    /**
     * @throws ApiException             SurveyMonkey answered with an error
     * @throws ConnectionException      there was no answer
     * @throws InvalidArgumentException the body cannot be sent as JSON
     * @throws InvalidResponseException the answer is not a JSON object
     */
    public function send(ApiRequest $request): \stdClass
    {
        $psrRequest = $this->psrRequest($request);

        for ($attempt = 0; ; $attempt++) {
            $result = $this->attempt($request, $psrRequest);
            if ($result instanceof \stdClass) {
                return $result;
            }

            $delay = $this->retryDelay($request, $result, $attempt);
            $this->logger->warning('SurveyMonkey {method} {path} failed: {reason}', [
                'method' => $request->method->value,
                'path' => $request->path,
                'reason' => $result->getMessage(),
                'retry_in_seconds' => $delay,
                'exception' => $result,
            ]);
            if ($delay === null) {
                throw $result;
            }
            ($this->sleep)($delay);
        }
    }

    private function attempt(ApiRequest $request, RequestInterface $psrRequest): \stdClass|TheKofException
    {
        $this->requestCount++;
        // Without the query: it can have the name or the email of a respondent.
        $this->logger->debug('SurveyMonkey {method} {path}', ['method' => $request->method->value, 'path' => $request->path]);

        try {
            $response = $this->http->sendRequest($psrRequest);
            $body = (string) $response->getBody();
        } catch (ClientExceptionInterface|\RuntimeException $e) {
            // A stream may also throw when the connection breaks in the middle of the body.
            return ConnectionException::during($request, $e);
        }

        $this->rateLimit = RateLimit::fromResponse($response) ?? $this->rateLimit;

        return self::decode($request, $response, $body);
    }

    private static function decode(ApiRequest $request, ResponseInterface $response, string $body): \stdClass|TheKofException
    {
        $status = $response->getStatusCode();
        $json = json_decode($body);
        if ($status < 200 || $status > 299) {
            return ApiException::fromResponse($request, $response, $json instanceof \stdClass ? $json : new \stdClass());
        }

        return $json instanceof \stdClass ? $json : InvalidResponseException::notAnObject($request, $status, $body);
    }

    /**
     * @return int|null in seconds, null to give up
     */
    private function retryDelay(ApiRequest $request, TheKofException $error, int $attempt): ?int
    {
        // SurveyMonkey did not run a request that it rejected with a 429. After any other failure it may have, and
        // repeating a POST could create the same thing twice.
        $canRetry = $error instanceof ApiException
            ? $error->status === 429 || ($request->method === Method::Get && in_array($error->status, [500, 502, 503, 504], true))
            : $error instanceof ConnectionException && $request->method === Method::Get && !$error->getPrevious() instanceof RequestExceptionInterface;
        if (!$canRetry || $attempt >= $this->config->maxRetries) {
            return null;
        }

        $delay = $error instanceof ApiException ? $error->retryAfter : null;
        // 1, 2, 4 ... seconds
        $delay ??= min(1 << min($attempt, 30), $this->config->maxRetryDelay);

        return $delay > $this->config->maxRetryDelay ? null : $delay;
    }

    private function psrRequest(ApiRequest $request): RequestInterface
    {
        $psrRequest = $this->requests->createRequest($request->method->value, $request->url)
            ->withHeader('Authorization', "Bearer {$this->config->accessToken}")
            ->withHeader('Accept', 'application/json');

        return $request->body === null ? $psrRequest : $psrRequest
            ->withHeader('Content-Type', 'application/json')
            ->withBody($this->streams->createStream($request->json()));
    }
}
