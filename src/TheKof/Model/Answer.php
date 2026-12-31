<?php

declare(strict_types=1);

namespace TheKof\Model;

use TheKof\Json;

/**
 * One picked option, or one text. The ids point to the options of the question.
 */
final readonly class Answer
{
    public ?int $choiceId;
    public ?int $rowId;
    public ?int $columnId;
    public ?int $otherId;
    public ?string $text;

    /** Everything that SurveyMonkey sent. */
    public \stdClass $raw;

    /**
     * @internal
     */
    public function __construct(Json $json, public int $questionId)
    {
        $this->choiceId = $json->int('choice_id');
        $this->rowId = $json->int('row_id');
        $this->columnId = $json->int('col_id');
        $this->otherId = $json->int('other_id');
        $this->text = $json->string('text');
        $this->raw = $json->data;
    }
}
