<?php

declare(strict_types=1);

namespace TheKof\Model;

use TheKof\Exception\DetailsNotLoadedException;
use TheKof\Json;

/**
 * What one person answered in one survey.
 */
final readonly class Response extends Model
{
    public ?int $surveyId;
    public ?int $collectorId;

    /** Only from an email or SMS collector. */
    public ?int $recipientId;

    /** Null if SurveyMonkey adds a status that this library does not know, see $raw->response_status. */
    public ?ResponseStatus $status;

    /** In seconds. */
    public ?int $totalTime;
    public ?\DateTimeImmutable $createdAt;
    public ?\DateTimeImmutable $modifiedAt;
    public ?string $customValue;
    public ?string $ipAddress;

    /** @var array<array-key, string> */
    public array $customVariables;

    /** @var list<Answer> of all pages. A question can have more than one */
    public array $answers;

    /**
     * @internal
     */
    public function __construct(Json $json)
    {
        parent::__construct($json);
        $this->surveyId = $json->int('survey_id');
        $this->collectorId = $json->int('collector_id');
        $this->recipientId = $json->int('recipient_id');
        $this->status = ResponseStatus::tryFrom($json->string('response_status') ?? '');
        $this->totalTime = $json->int('total_time');
        $this->createdAt = $json->date('date_created');
        $this->modifiedAt = $json->date('date_modified');
        $this->customValue = $json->string('custom_value');
        $this->ipAddress = $json->string('ip_address');
        $this->customVariables = $json->strings('custom_variables') ?? [];

        $answers = [];
        foreach ($json->objects('pages') as $page) {
            foreach ($page->objects('questions') as $question) {
                foreach ($question->objects('answers') as $answer) {
                    $answers[] = new Answer($answer, $question->id());
                }
            }
        }
        $this->answers = $answers;
    }

    /**
     * Puts the questions of the survey next to the answers.
     *
     * @param Survey $survey from details()
     *
     * @return array<int, AnsweredQuestion> by question id, in the order of the response
     *
     * @throws DetailsNotLoadedException
     */
    public function withQuestions(Survey $survey): array
    {
        $questions = $survey->questions();
        $byQuestion = [];
        foreach ($this->answers as $answer) {
            $byQuestion[$answer->questionId][] = $answer;
        }

        return array_map(
            static fn(array $answers): AnsweredQuestion => new AnsweredQuestion($questions[$answers[0]->questionId] ?? null, $answers),
            $byQuestion,
        );
    }
}
