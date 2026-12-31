<?php

declare(strict_types=1);

namespace TheKof\Model;

final readonly class AnsweredQuestion
{
    /**
     * @internal
     *
     * @param Question|null          $question null if it is not in the survey any more
     * @param non-empty-list<Answer> $answers
     */
    public function __construct(public ?Question $question, public array $answers) {}

    /**
     * The answers as a person reads them, for example "Service: Very good" for a matrix.
     *
     * @return list<string>
     */
    public function texts(): array
    {
        return array_map($this->describe(...), $this->answers);
    }

    private function describe(Answer $answer): string
    {
        $parts = [];
        foreach ([$answer->rowId, $answer->columnId, $answer->choiceId, $answer->otherId] as $id) {
            $option = $id === null ? null : $this->question?->option($id);
            $text = rtrim($option->text ?? '', ': ');
            $parts[] = $text === '' ? (string) $option?->weight : $text;
        }
        $parts[] = $answer->text;

        return implode(': ', array_filter($parts, static fn(?string $part): bool => $part !== null && $part !== ''));
    }
}
