<?php

declare(strict_types=1);

namespace TheKof\Model;

use TheKof\Json;

/**
 * Something that a respondent can pick: a choice, a row, a column or the "other" field.
 */
final readonly class AnswerOption extends Model
{
    public string $text;
    public ?int $position;

    /** The value of a rating. Stars have only this, their text is empty. */
    public ?int $weight;

    /** @var array<int, self> only a column of a matrix_menu has them */
    public array $choices;

    /**
     * @internal
     */
    public function __construct(Json $json)
    {
        parent::__construct($json);
        $this->text = $json->string('text') ?? '';
        $this->position = $json->int('position');
        $this->weight = $json->int('weight');
        $this->choices = self::byId($json->objects('choices'));
    }

    /**
     * @internal
     *
     * @param list<Json> $options
     *
     * @return array<int, self>
     */
    public static function byId(array $options): array
    {
        $byId = [];
        foreach ($options as $json) {
            $option = new self($json);
            $byId[$option->id] = $option;
        }

        return $byId;
    }
}
