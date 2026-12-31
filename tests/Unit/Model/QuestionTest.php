<?php

declare(strict_types=1);

namespace TheKof\Tests\Unit\Model;

use TheKof\Json;
use TheKof\Model\Question;
use TheKof\Tests\Fixtures\ApiTestCase;

final class QuestionTest extends ApiTestCase
{
    public function testAPageHasItsFields(): void
    {
        $this->answer('survey_details');
        $pages = $this->surveyMonkey->survey(1001)->details()->pages ?? [];
        $page = $pages[0] ?? self::fail('There are no pages');

        self::assertSame([11, 'Pets', 'About animals', 1], [$page->id, $page->title, $page->description, $page->position]);
        self::assertSame([101, 102, 103], array_map(static fn(Question $question): int => $question->id, $page->questions));
        self::assertSame(3, $page->raw->question_count);
    }

    public function testAPageCanBeAlmostEmpty(): void
    {
        $this->http->json(['id' => 1, 'pages' => [['id' => 11, 'questions' => null], 'wrong']]);
        $pages = $this->surveyMonkey->survey(1)->details()->pages ?? [];

        self::assertCount(1, $pages);
        self::assertSame(['', '', null, []], [$pages[0]->title, $pages[0]->description, $pages[0]->position, $pages[0]->questions]);
    }

    public function testAChoiceQuestionWithAnOtherField(): void
    {
        $question = $this->question(101);

        self::assertSame('Which monkey would you rather have as a pet?', $question->heading);
        self::assertSame(['single_choice', 'vertical', 1], [$question->family, $question->subtype, $question->position]);
        self::assertSame([1011, 1012], array_keys($question->choices));
        self::assertSame(['Capuchin', 1, []], [$question->option(1011)?->text, $question->option(1011)?->position, $question->option(1011)?->choices]);
        self::assertSame('Other (please specify)', $question->other?->text);
        self::assertSame($question->other, $question->option(1019));
        self::assertSame([[], []], [$question->rows, $question->columns]);
        self::assertNull($question->option(1));
    }

    public function testAMatrixFindsItsRowsAndChoices(): void
    {
        $question = $this->question(201);

        self::assertSame([2011, 2012], array_keys($question->rows));
        self::assertSame([2015, 2016], array_keys($question->choices));
        self::assertSame('Father', $question->option(2012)?->text);
        self::assertSame('Vanilla', $question->option(2016)?->text);
        self::assertNull($question->other);
    }

    public function testAMatrixMenuFindsTheChoicesOfItsColumns(): void
    {
        $question = $this->question(202);

        self::assertSame([2023, 2024], array_keys($question->columns));
        self::assertSame([20231, 20232], array_keys(($question->columns[2023] ?? null)->choices ?? []));
        self::assertSame('Flavor', $question->option(2024)?->text);
        self::assertSame('Chunky', $question->option(20232)?->text);
        self::assertSame('Full', $question->option(20242)?->text);
        self::assertNull($question->option(1));
    }

    public function testAQuestionWithoutAnswersHasNoOptions(): void
    {
        $question = $this->question(103);

        self::assertSame([[], [], []], [$question->choices, $question->rows, $question->columns]);
        self::assertNull($question->other);
        self::assertNull($question->option(103));
    }

    public function testMissingAndWrongFieldsDoNotBreakIt(): void
    {
        $this->http->json(['id' => 1, 'pages' => [['id' => 2, 'questions' => [[
            'id' => 3,
            'headings' => [['image' => ['url' => 'https://www.example.com/a.png']]],
            'family' => 5,
            'position' => 'first',
            'answers' => ['choices' => [['id' => 4, 'text' => null], 'wrong'], 'rows' => 'wrong', 'other' => 'wrong'],
        ]]]]]);
        $question = $this->surveyMonkey->survey(1)->details()->questions()[3] ?? self::fail('The question is missing');

        self::assertNull($question->heading);
        self::assertNull($question->family);
        self::assertNull($question->subtype);
        self::assertNull($question->position);
        self::assertSame([4], array_keys($question->choices));
        self::assertSame(['', null], [$question->option(4)?->text, $question->option(4)?->position]);
        self::assertSame([], $question->rows);
        self::assertNull($question->other);
    }

    private function question(int $id): Question
    {
        $this->answer('survey_details');

        return $this->surveyMonkey->survey(1001)->details()->questions()[$id] ?? self::fail("Question {$id} is missing");
    }

    public function testTheOtherFieldCanBeInAList(): void
    {
        $question = new Question(new Json((object) ['id' => '1', 'answers' => (object) ['other' => [(object) ['id' => '9', 'text' => 'Other']]]]));

        self::assertSame('Other', $question->option(9)?->text);
    }
}
