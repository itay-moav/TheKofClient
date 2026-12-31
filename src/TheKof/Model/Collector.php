<?php

declare(strict_types=1);

namespace TheKof\Model;

use TheKof\Endpoint\CollectorEndpoint;
use TheKof\Endpoint\ResponsesEndpoint;
use TheKof\Exception\TheKofException;
use TheKof\Http\Transport;
use TheKof\Json;

/**
 * A way to collect responses, for example a link. A list has only the id and name, load() gets the rest.
 * What was not loaded is null.
 */
final readonly class Collector extends Model
{
    public string $name;

    /** Null if SurveyMonkey has a type that this library does not know, see $raw->type. */
    public ?CollectorType $type;
    public ?CollectorStatus $status;
    public ?int $surveyId;
    public ?int $responseCount;

    /** Send people here to take the survey. Only a web link has it. */
    public ?string $url;
    public ?string $redirectUrl;
    public ?RedirectType $redirectType;
    public ?bool $allowMultipleResponses;
    public ?\DateTimeImmutable $createdAt;
    public ?\DateTimeImmutable $modifiedAt;

    private CollectorEndpoint $endpoint;

    /**
     * @internal
     */
    public function __construct(Json $json, Transport $transport)
    {
        parent::__construct($json);
        $this->endpoint = new CollectorEndpoint($transport, $this->id);
        $this->name = $json->string('name') ?? '';
        $this->type = CollectorType::tryFrom($json->string('type') ?? '');
        $this->status = CollectorStatus::tryFrom($json->string('status') ?? '');
        $this->surveyId = $json->int('survey_id');
        $this->responseCount = $json->int('response_count');
        $this->url = $json->string('url');
        $this->redirectUrl = $json->string('redirect_url');
        $this->redirectType = RedirectType::tryFrom($json->string('redirect_type') ?? '');
        $this->allowMultipleResponses = $json->bool('allow_multiple_responses');
        $this->createdAt = $json->date('date_created');
        $this->modifiedAt = $json->date('date_modified');
    }

    /**
     * The collector with all its fields. Sends a request only if this one came from a list.
     *
     * @throws TheKofException
     */
    public function load(): self
    {
        // A list can include some of the fields, but never this one.
        return property_exists($this->raw, 'redirect_type') ? $this : $this->endpoint->get();
    }

    /**
     * @param array<string, mixed> $changes see CollectorEndpoint::update()
     *
     * @throws TheKofException
     */
    public function update(array $changes): self
    {
        return $this->endpoint->update($changes);
    }

    public function responses(): ResponsesEndpoint
    {
        return $this->endpoint->responses();
    }
}
