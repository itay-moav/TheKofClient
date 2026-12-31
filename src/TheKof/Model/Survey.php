<?php

declare(strict_types=1);

namespace TheKof\Model;

use TheKof\Endpoint\CollectorsEndpoint;
use TheKof\Endpoint\ResponsesEndpoint;
use TheKof\Endpoint\SurveyEndpoint;
use TheKof\Exception\DetailsNotLoadedException;
use TheKof\Exception\TheKofException;
use TheKof\Http\Transport;
use TheKof\Json;

/**
 * A list has only the id, title and nickname. load() gets the rest, details() also the pages and questions.
 * What was not loaded is null.
 */
final readonly class Survey extends Model
{
    public string $title;
    public string $nickname;
    public ?string $language;
    public ?int $questionCount;
    public ?int $pageCount;
    public ?int $responseCount;
    public ?\DateTimeImmutable $createdAt;
    public ?\DateTimeImmutable $modifiedAt;
    public ?string $previewUrl;
    public ?string $editUrl;
    public ?string $collectUrl;
    public ?string $analyzeUrl;

    /** @var array<array-key, string>|null */
    public ?array $customVariables;

    /** @var list<SurveyPage>|null */
    public ?array $pages;

    private SurveyEndpoint $endpoint;

    /**
     * @internal
     */
    public function __construct(Json $json, Transport $transport)
    {
        parent::__construct($json);
        $this->endpoint = new SurveyEndpoint($transport, $this->id);
        $this->title = $json->string('title') ?? '';
        $this->nickname = $json->string('nickname') ?? '';
        $this->language = $json->string('language');
        $this->questionCount = $json->int('question_count');
        $this->pageCount = $json->int('page_count');
        $this->responseCount = $json->int('response_count');
        $this->createdAt = $json->date('date_created');
        $this->modifiedAt = $json->date('date_modified');
        $this->previewUrl = $json->string('preview');
        $this->editUrl = $json->string('edit_url');
        $this->collectUrl = $json->string('collect_url');
        $this->analyzeUrl = $json->string('analyze_url');
        $this->customVariables = $json->strings('custom_variables');
        $this->pages = isset($json->data->pages)
            ? array_map(static fn(Json $page): SurveyPage => new SurveyPage($page), $json->objects('pages'))
            : null;
    }

    /**
     * The survey with all its fields. Sends a request only if this one came from a list.
     *
     * @throws TheKofException
     */
    public function load(): self
    {
        // A list can include some of the fields, but never this one.
        return $this->customVariables === null ? $this->endpoint->get() : $this;
    }

    /**
     * The survey with its pages and questions. Sends a request only if they are missing.
     *
     * @throws TheKofException
     */
    public function details(): self
    {
        return $this->pages === null ? $this->endpoint->details() : $this;
    }

    /**
     * @param array<string, mixed> $changes see SurveyEndpoint::update()
     *
     * @throws TheKofException
     */
    public function update(array $changes): self
    {
        return $this->endpoint->update($changes);
    }

    public function collectors(): CollectorsEndpoint
    {
        return $this->endpoint->collectors();
    }

    public function responses(): ResponsesEndpoint
    {
        return $this->endpoint->responses();
    }

    /**
     * All questions of all pages, by id.
     *
     * @return array<int, Question>
     *
     * @throws DetailsNotLoadedException
     */
    public function questions(): array
    {
        $pages = $this->pages ?? throw new DetailsNotLoadedException("Call details() before you ask survey {$this->id} for its questions");
        $questions = [];
        foreach ($pages as $page) {
            foreach ($page->questions as $question) {
                $questions[$question->id] = $question;
            }
        }

        return $questions;
    }
}
