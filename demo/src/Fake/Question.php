<?php

declare(strict_types=1);

namespace TheKof\Demo\Fake;

use Random\Randomizer;

/**
 * A question that knows how to answer itself. All ids come from the id of the question.
 */
final readonly class Question
{
    private const int FIRST_ROW = 51;
    private const int OTHER = 99;

    /**
     * @param array<array-key, int> $choices the text => how popular it is
     * @param list<string>          $rows
     * @param list<string>          $texts   what people type
     */
    private function __construct(
        private string $family,
        private string $subtype,
        private string $heading,
        private array $choices = [],
        private array $rows = [],
        private array $texts = [],
        private ?string $other = null,
    ) {}

    /**
     * @param array<array-key, int> $choices
     * @param list<string>          $texts   for the "other" field
     */
    public static function single(string $heading, array $choices, ?string $other = null, array $texts = []): self
    {
        return new self('single_choice', 'vertical', $heading, $choices, texts: $texts, other: $other);
    }

    /**
     * @param array<array-key, int> $choices the popularity is in percent
     */
    public static function multiple(string $heading, array $choices): self
    {
        return new self('multiple_choice', 'vertical', $heading, $choices);
    }

    /**
     * @param list<string>          $rows
     * @param array<array-key, int> $choices
     */
    public static function matrix(string $heading, array $rows, array $choices): self
    {
        return new self('matrix', 'rating', $heading, $choices, $rows);
    }

    /**
     * @param list<string> $texts
     */
    public static function open(string $heading, array $texts, string $subtype = 'essay'): self
    {
        return new self('open_ended', $subtype, $heading, texts: $texts);
    }

    public static function introduction(string $heading): self
    {
        return new self('presentation', 'descriptive_text', $heading);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(int $id, int $position): array
    {
        $answers = array_filter([
            'choices' => $this->options($id + 1, array_keys($this->choices)),
            'rows' => $this->options($id + self::FIRST_ROW, $this->rows),
            'other' => $this->other === null ? [] : ['id' => (string) ($id + self::OTHER), 'text' => $this->other, 'visible' => true, 'is_answer_choice' => true],
        ], static fn(array $options): bool => $options !== []);

        return [
            'id' => (string) $id,
            'position' => $position,
            'visible' => true,
            'family' => $this->family,
            'subtype' => $this->subtype,
            'headings' => [['heading' => $this->heading]],
        ] + ($answers === [] ? [] : ['answers' => $answers]);
    }

    /**
     * @return list<array<string, string>> empty if the person skipped the question
     */
    public function answer(int $id, Randomizer $random): array
    {
        return match ($this->family) {
            'single_choice' => $this->other !== null && $random->getInt(1, 12) === 1
                ? [['other_id' => (string) ($id + self::OTHER), 'text' => $this->text($random)]]
                : [['choice_id' => (string) ($id + 1 + $this->pick($random))]],
            'multiple_choice' => $this->pickSome($id, $random),
            'matrix' => $this->pickPerRow($id, $random),
            'open_ended' => $random->getInt(1, 100) <= 45 ? [['text' => $this->text($random)]] : [],
            default => [],
        };
    }

    /**
     * @param list<array-key> $texts
     *
     * @return list<array<string, mixed>>
     */
    private function options(int $firstId, array $texts): array
    {
        return array_map(static fn(int $index, int|string $text): array => [
            'id' => (string) ($firstId + $index),
            'position' => $index + 1,
            'text' => (string) $text,
            'visible' => true,
        ], array_keys($texts), $texts);
    }

    /**
     * @return int the index of a choice
     */
    private function pick(Randomizer $random): int
    {
        $left = $random->getInt(1, max(1, array_sum($this->choices)));
        foreach (array_values($this->choices) as $index => $weight) {
            $left -= $weight;
            if ($left <= 0) {
                return $index;
            }
        }

        return 0;
    }

    /**
     * @return list<array<string, string>>
     */
    private function pickSome(int $id, Randomizer $random): array
    {
        $answers = [];
        foreach (array_values($this->choices) as $index => $percent) {
            if ($random->getInt(1, 100) <= $percent) {
                $answers[] = ['choice_id' => (string) ($id + 1 + $index)];
            }
        }

        return $answers;
    }

    /**
     * @return list<array<string, string>>
     */
    private function pickPerRow(int $id, Randomizer $random): array
    {
        $answers = [];
        foreach (array_keys($this->rows) as $row) {
            // Later rows score a bit lower, so the rows do not all look the same.
            $lower = $random->getInt(1, 100) <= $row * 22 ? 1 : 0;
            $answers[] = [
                'row_id' => (string) ($id + self::FIRST_ROW + $row),
                'choice_id' => (string) ($id + 1 + max(0, $this->pick($random) - $lower)),
            ];
        }

        return $answers;
    }

    private function text(Randomizer $random): string
    {
        return $this->texts === [] ? '' : $this->texts[$random->getInt(0, count($this->texts) - 1)] ?? '';
    }
}
