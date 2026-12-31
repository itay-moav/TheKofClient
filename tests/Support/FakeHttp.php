<?php

declare(strict_types=1);

namespace TheKof\Tests\Support;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * A PSR-18 client that answers from a queue and keeps what was sent.
 */
final class FakeHttp implements ClientInterface
{
    /** @var list<RequestInterface> */
    public private(set) array $sent = [];

    /** @var list<ResponseInterface|\Throwable> */
    private array $queue = [];

    public function queue(ResponseInterface|\Throwable ...$results): self
    {
        $this->queue = [...$this->queue, ...array_values($results)];

        return $this;
    }

    /**
     * @param array<array-key, mixed> $body    an empty array is sent as {}
     * @param array<string, string>   $headers
     */
    public function json(array $body, int $status = 200, array $headers = []): self
    {
        return $this->queue(new Response(
            $status,
            ['Content-Type' => 'application/json'] + $headers,
            json_encode($body === [] ? new \stdClass() : $body, JSON_THROW_ON_ERROR),
        ));
    }

    #[\Override]
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->sent[] = $request;
        $result = array_shift($this->queue)
            ?? throw new \LogicException("Nothing is queued for {$request->getMethod()} {$request->getUri()}");

        return $result instanceof \Throwable ? throw $result : $result;
    }
}
