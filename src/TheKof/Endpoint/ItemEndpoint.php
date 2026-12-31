<?php

declare(strict_types=1);

namespace TheKof\Endpoint;

use TheKof\Exception\InvalidArgumentException;
use TheKof\Exception\TheKofException;
use TheKof\Http\ApiRequest;
use TheKof\Http\Method;
use TheKof\Http\Transport;
use TheKof\Json;
use TheKof\Model\Model;

/**
 * One item with a known id.
 *
 * @template T of Model
 */
abstract readonly class ItemEndpoint
{
    /**
     * @internal
     *
     * @throws InvalidArgumentException
     */
    public function __construct(protected Transport $transport, public int $id)
    {
        if ($id < 1) {
            throw new InvalidArgumentException("[{$id}] is not an id");
        }
    }

    /**
     * What get() would send.
     */
    public function request(): ApiRequest
    {
        return $this->build($this->path());
    }

    /**
     * @return T
     *
     * @throws TheKofException a NotFoundException if there is no such item
     */
    public function get(): Model
    {
        return $this->fetch($this->request());
    }

    abstract protected function path(): string;

    /**
     * @return T
     */
    abstract protected function hydrate(Json $json): Model;

    /**
     * @param array<string, mixed>|null $body
     */
    protected function build(string $path, Method $method = Method::Get, ?array $body = null): ApiRequest
    {
        return new ApiRequest($this->transport->config->baseUri, $path, $method, body: $body);
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @throws InvalidArgumentException
     */
    protected function buildUpdate(array $changes): ApiRequest
    {
        return $changes === []
            ? throw new InvalidArgumentException("There is nothing to change in {$this->path()}")
            : $this->build($this->path(), Method::Patch, $changes);
    }

    /**
     * @return T
     */
    protected function fetch(ApiRequest $request): Model
    {
        return $this->hydrate(new Json($this->transport->send($request)));
    }
}
