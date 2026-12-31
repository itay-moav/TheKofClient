<?php

declare(strict_types=1);

namespace TheKof\Endpoint;

use TheKof\Http\Transport;
use TheKof\Json;
use TheKof\Model\Response;

/**
 * GET /surveys/{id}/responses/{id}/details
 *
 * @extends ItemEndpoint<Response>
 */
final readonly class ResponseEndpoint extends ItemEndpoint
{
    /**
     * @internal
     */
    public function __construct(Transport $transport, int $id, private string $surveyPath)
    {
        parent::__construct($transport, $id);
    }

    #[\Override]
    protected function path(): string
    {
        return "{$this->surveyPath}/responses/{$this->id}/details";
    }

    #[\Override]
    protected function hydrate(Json $json): Response
    {
        return new Response($json);
    }
}
