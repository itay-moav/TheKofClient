<?php

declare(strict_types=1);

namespace TheKof\Model;

use TheKof\Json;

final readonly class Question extends Model
{
    /** Can have HTML. Null if it is only an image. The first one if the question has random variants, see $raw->headings. */
    public ?string $heading;

    /** For example single_choice, matrix or open_ended. */
    public ?string $family;
    public ?string $subtype;
    public ?int $position;

    /** @var array<int, AnswerOption> by id */
    public array $choices;

    /** @var array<int, AnswerOption> by id */
    public array $rows;

    /** @var array<int, AnswerOption> by id. Columns of a matrix_menu have choices of their own */
    public array $columns;

    /** The "Other (please specify)" field. */
    public ?AnswerOption $other;

    /**
     * @internal
     */
    public function __construct(Json $json)
    {
        parent::__construct($json);
        $this->heading = array_first($json->objects('headings'))?->string('heading');
        $this->family = $json->string('family');
        $this->subtype = $json->string('subtype');
        $this->position = $json->int('position');

        $answers = $json->object('answers');
        $this->choices = AnswerOption::byId($answers?->objects('choices') ?? []);
        $this->rows = AnswerOption::byId($answers?->objects('rows') ?? []);
        $this->columns = AnswerOption::byId($answers?->objects('cols') ?? []);
        $other = $answers?->object('other') ?? array_first($answers?->objects('other') ?? []);
        $this->other = $other === null ? null : new AnswerOption($other);
    }

    /**
     * Any choice, row, column or "other" field of this question.
     */
    public function option(int $id): ?AnswerOption
    {
        $option = $this->choices[$id] ?? $this->rows[$id] ?? $this->columns[$id] ?? null;
        foreach ($this->columns as $column) {
            $option ??= $column->choices[$id] ?? null;
        }

        return $option ?? ($this->other?->id === $id ? $this->other : null);
    }
}
