<?php

declare(strict_types=1);

namespace TheKof\Endpoint;

use TheKof\Exception\InvalidArgumentException;
use TheKof\Exception\TheKofException;
use TheKof\Http\ApiRequest;
use TheKof\Json;
use TheKof\Model\Collector;

/**
 * GET and PATCH /collectors/{id}, and its responses
 *
 * @extends ItemEndpoint<Collector>
 */
final readonly class CollectorEndpoint extends ItemEndpoint
{
    /**
     * What update() would send.
     *
     * @param array<string, mixed> $changes
     *
     * @throws InvalidArgumentException if there is nothing in it
     */
    public function updateRequest(array $changes): ApiRequest
    {
        return $this->buildUpdate($changes);
    }

    /**
     * Changes only the fields that you pass.
     *
     * @param array<string, mixed> $changes as in SurveyMonkey's docs: name, status, redirect_url ...
     *
     * @throws TheKofException
     */
    public function update(array $changes): Collector
    {
        return $this->fetch($this->updateRequest($changes));
    }

    /**
     * Full responses, with the answers.
     */
    public function responses(): ResponsesEndpoint
    {
        return new ResponsesEndpoint($this->transport, "{$this->path()}/responses/bulk");
    }

    #[\Override]
    protected function path(): string
    {
        return "/collectors/{$this->id}";
    }

    #[\Override]
    protected function hydrate(Json $json): Collector
    {
        return new Collector($json, $this->transport);
    }
}
