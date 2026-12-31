<?php

declare(strict_types=1);

namespace TheKof\Endpoint;

use TheKof\Json;
use TheKof\Model\Response;

/**
 * GET /surveys/{id}/responses/bulk and /collectors/{id}/responses/bulk. SurveyMonkey allows up to 100 per page.
 *
 * @extends ListEndpoint<Response>
 */
final readonly class ResponsesEndpoint extends ListEndpoint
{
    #[\Override]
    protected function hydrate(Json $json): Response
    {
        return new Response($json);
    }
}
