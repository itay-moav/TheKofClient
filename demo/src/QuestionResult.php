<?php

declare(strict_types=1);

namespace TheKof\Demo;

use TheKof\Exception\DetailsNotLoadedException;
use TheKof\Model\Question;
use TheKof\Model\Response;
use TheKof\Model\Survey;

/**
 * What all people together answered to one question.
 */
final readonly class QuestionResult
{
    /**
     * @param list<ResultGroup> $groups one, or one per row of a matrix. Empty if there is nothing to choose
     * @param list<string>      $texts  what people typed
     */
    private function __construct(public Question $question, public int $answered, public array $groups, public array $texts) {}

    /**
     * @param Survey             $survey    from details()
     * @param iterable<Response> $responses
     *
     * @return array<int, self> by question id
     *
     * @throws DetailsNotLoadedException
     */
    public static function of(Survey $survey, iterable $responses): array
    {
        $answered = $counts = $people = $texts = [];
        foreach ($responses as $response) {
            foreach ($response->withQuestions($survey) as $id => $item) {
                $answered[$id] = ($answered[$id] ?? 0) + 1;
                $rows = [];
                foreach ($item->answers as $answer) {
                    $row = $answer->rowId ?? 0;
                    $rows[$row] = true;
                    $choice = $answer->choiceId ?? $answer->otherId ?? 0;
                    $counts[$id][$row][$choice] = ($counts[$id][$row][$choice] ?? 0) + 1;
                }
                foreach (array_keys($rows) as $row) {
                    $people[$id][$row] = ($people[$id][$row] ?? 0) + 1;
                }
                if (($item->question->choices ?? []) === []) {
                    $texts[$id][] = implode(', ', $item->texts());
                } else {
                    foreach ($item->answers as $answer) {
                        $texts[$id][] = $answer->text ?? '';
                    }
                }
            }
        }

        $results = [];
        foreach ($survey->questions() as $id => $question) {
            $options = $question->choices + ($question->other === null ? [] : [$question->other->id => $question->other]);
            $groups = [];
            foreach ($question->choices === [] ? [] : ($question->rows ?: [0 => null]) as $row => $option) {
                $choices = [];
                foreach ($options as $choice => $choiceOption) {
                    $choices[] = ['label' => $choiceOption->text, 'count' => $counts[$id][$row][$choice] ?? 0];
                }
                $groups[] = new ResultGroup($option->text ?? '', $people[$id][$row] ?? 0, $choices);
            }
            $results[$id] = new self(
                $question,
                $answered[$id] ?? 0,
                $groups,
                array_values(array_filter($texts[$id] ?? [], static fn(string $text): bool => trim($text) !== '')),
            );
        }

        return $results;
    }
}
