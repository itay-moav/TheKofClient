<?php

declare(strict_types=1);

namespace TheKof\Endpoint;

use TheKof\Exception\TheKofException;
use TheKof\Http\ApiRequest;
use TheKof\Http\Method;
use TheKof\Http\Transport;
use TheKof\Json;
use TheKof\Model\Survey;

/**
 * GET and POST /surveys
 *
 * @extends ListEndpoint<Survey>
 */
final readonly class SurveysEndpoint extends ListEndpoint
{
    /**
     * @internal
     */
    public function __construct(Transport $transport)
    {
        parent::__construct($transport, '/surveys');
    }

    /**
     * What create() would send.
     *
     * @param array<string, mixed> $fields
     */
    public function createRequest(string $title, array $fields = []): ApiRequest
    {
        return new ApiRequest($this->request->baseUri, $this->request->path, Method::Post, body: SurveyEndpoint::body(['title' => $title] + $fields));
    }

    /**
     * @param array<string, mixed> $fields as in SurveyMonkey's docs: nickname, language, from_survey_id ...
     *
     * @throws TheKofException
     */
    public function create(string $title, array $fields = []): Survey
    {
        return $this->hydrate(new Json($this->transport->send($this->createRequest($title, $fields))));
    }

    #[\Override]
    protected function hydrate(Json $json): Survey
    {
        return new Survey($json, $this->transport);
    }
}
