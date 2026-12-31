<?php

declare(strict_types=1);

namespace TheKof\Model;

use TheKof\Json;

final readonly class SurveyPage extends Model
{
    public string $title;
    public string $description;
    public ?int $position;

    /** @var list<Question> */
    public array $questions;

    /**
     * @internal
     */
    public function __construct(Json $json)
    {
        parent::__construct($json);
        $this->title = $json->string('title') ?? '';
        $this->description = $json->string('description') ?? '';
        $this->position = $json->int('position');
        $this->questions = array_map(static fn(Json $question): Question => new Question($question), $json->objects('questions'));
    }
}
