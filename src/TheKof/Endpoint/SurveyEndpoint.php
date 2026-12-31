<?php

declare(strict_types=1);

namespace TheKof\Endpoint;

use TheKof\Exception\InvalidArgumentException;
use TheKof\Exception\TheKofException;
use TheKof\Http\ApiRequest;
use TheKof\Json;
use TheKof\Model\Survey;

/**
 * GET and PATCH /surveys/{id}, and what belongs to the survey
 *
 * @extends ItemEndpoint<Survey>
 */
final readonly class SurveyEndpoint extends ItemEndpoint
{
    /**
     * What details() would send.
     */
    public function detailsRequest(): ApiRequest
    {
        return $this->build("{$this->path()}/details");
    }

    /**
     * The survey with its pages and questions.
     *
     * @throws TheKofException
     */
    public function details(): Survey
    {
        return $this->fetch($this->detailsRequest());
    }

    /**
     * What update() would send.
     *
     * @param array<string, mixed> $changes
     *
     * @throws InvalidArgumentException
     */
    public function updateRequest(array $changes): ApiRequest
    {
        return $this->buildUpdate(self::body($changes));
    }

    /**
     * Changes only the fields that you pass. SurveyMonkey replaces custom_variables as a whole, so send the old ones too:
     *
     *     $endpoint->update(['custom_variables' => ['new' => 'x'] + $survey->customVariables]);
     *
     * @param array<string, mixed> $changes as in SurveyMonkey's docs: title, nickname, custom_variables ...
     *
     * @throws TheKofException
     */
    public function update(array $changes): Survey
    {
        return $this->fetch($this->updateRequest($changes));
    }

    public function collectors(): CollectorsEndpoint
    {
        return new CollectorsEndpoint($this->transport, "{$this->path()}/collectors");
    }

    /**
     * Full responses, with the answers.
     */
    public function responses(): ResponsesEndpoint
    {
        return new ResponsesEndpoint($this->transport, "{$this->path()}/responses/bulk");
    }

    /**
     * @throws InvalidArgumentException if the id is not positive
     */
    public function response(int $id): ResponseEndpoint
    {
        return new ResponseEndpoint($this->transport, $id, $this->path());
    }

    /**
     * An empty PHP array would be sent as a JSON list, and SurveyMonkey wants an object.
     *
     * @internal
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    public static function body(array $fields): array
    {
        if (is_array($fields['custom_variables'] ?? null)) {
            $fields['custom_variables'] = (object) $fields['custom_variables'];
        }

        return $fields;
    }

    #[\Override]
    protected function path(): string
    {
        return "/surveys/{$this->id}";
    }

    #[\Override]
    protected function hydrate(Json $json): Survey
    {
        return new Survey($json, $this->transport);
    }
}
