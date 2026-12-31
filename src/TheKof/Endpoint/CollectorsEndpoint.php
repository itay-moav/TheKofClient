<?php

declare(strict_types=1);

namespace TheKof\Endpoint;

use TheKof\Exception\TheKofException;
use TheKof\Http\ApiRequest;
use TheKof\Http\Method;
use TheKof\Json;
use TheKof\Model\Collector;
use TheKof\Model\NewCollector;

/**
 * GET and POST /surveys/{id}/collectors
 *
 * @extends ListEndpoint<Collector>
 */
final readonly class CollectorsEndpoint extends ListEndpoint
{
    /**
     * What create() would send.
     */
    public function createRequest(NewCollector $collector): ApiRequest
    {
        return new ApiRequest($this->request->baseUri, $this->request->path, Method::Post, body: $collector->toArray());
    }

    /**
     * @throws TheKofException
     */
    public function create(NewCollector $collector): Collector
    {
        return $this->hydrate(new Json($this->transport->send($this->createRequest($collector))));
    }

    #[\Override]
    protected function hydrate(Json $json): Collector
    {
        return new Collector($json, $this->transport);
    }
}
