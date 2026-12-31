<?php

declare(strict_types=1);

namespace TheKof\Tests\Unit\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use TheKof\Exception\DetailsNotLoadedException;
use TheKof\Json;
use TheKof\Model\Answer;
use TheKof\Model\AnsweredQuestion;
use TheKof\Model\Question;
use TheKof\Model\Response;
use TheKof\Model\ResponseStatus;
use TheKof\Tests\Fixtures\ApiTestCase;

final class ResponseTest extends ApiTestCase
{
    public function testHasTheFieldsOfAFullResponse(): void
    {
        $response = $this->response(['recipient_id' => '8001', 'custom_value' => 'abc']);

        self::assertSame(9001, $response->id);
        self::assertSame(1001, $response->surveyId);
        self::assertSame(3001, $response->collectorId);
        self::assertSame(8001, $response->recipientId);
        self::assertSame(ResponseStatus::Completed, $response->status);
        self::assertSame(144, $response->totalTime);
        self::assertSame('2026-03-01T10:00:00+00:00', $response->createdAt?->format(DATE_ATOM));
        self::assertSame('2026-03-01T10:02:24+00:00', $response->modifiedAt?->format(DATE_ATOM));
        self::assertSame('abc', $response->customValue);
        self::assertSame('192.0.2.10', $response->ipAddress);
        self::assertSame(['region' => 'north'], $response->customVariables);
        self::assertSame('default', $response->raw->collection_mode);
    }

    public function testAWebLinkHasNoRecipient(): void
    {
        self::assertNull($this->response()->recipientId);
    }

    public function testMissingAndUnknownValuesDoNotBreakIt(): void
    {
        $this->http->json(['id' => 1, 'response_status' => 'abandoned', 'custom_variables' => [], 'pages' => null]);
        $response = $this->surveyMonkey->survey(1001)->response(1)->get();

        self::assertNull($response->surveyId);
        self::assertNull($response->collectorId);
        self::assertNull($response->status);
        self::assertSame('abandoned', $response->raw->response_status);
        self::assertNull($response->totalTime);
        self::assertNull($response->createdAt);
        self::assertNull($response->modifiedAt);
        self::assertNull($response->customValue);
        self::assertNull($response->ipAddress);
        self::assertSame([], $response->customVariables);
        self::assertSame([], $response->answers);
    }

    public function testAnswersAreThoseOfAllPagesInOrder(): void
    {
        self::assertSame(
            [
                [101, 1012, null, null, null, null],
                [101, null, null, null, 1019, 'A gorilla'],
                [102, 1021, null, null, null, null],
                [102, 1023, null, null, null, null],
                [103, null, null, null, null, 'They are funny'],
                [201, 2015, 2011, null, null, null],
                [201, 2016, 2012, null, null, null],
                [202, 20232, 2021, 2023, null, null],
                [202, 20241, 2022, 2024, null, null],
                [203, null, 2031, null, null, 'Vanilla'],
                [203, null, 2032, null, null, 'Mint'],
                [999, 9991, null, null, null, null],
                [999, null, null, null, null, 'From a deleted question'],
            ],
            array_map(
                static fn(Answer $a): array => [$a->questionId, $a->choiceId, $a->rowId, $a->columnId, $a->otherId, $a->text],
                $this->response()->answers,
            ),
        );
    }

    public function testAnAnswerKeepsTheFieldsWithoutAProperty(): void
    {
        $this->http->json(['id' => 1, 'pages' => [['id' => 2, 'questions' => [['id' => 3, 'answers' => [
            ['choice_id' => '4', 'row_id' => '', 'text' => null, 'choice_metadata' => ['weight' => '5']],
            'wrong',
        ]]]]]]);
        $answers = $this->surveyMonkey->survey(1001)->response(1)->get()->answers;

        self::assertCount(1, $answers);
        self::assertSame([4, null, null], [$answers[0]->choiceId, $answers[0]->rowId, $answers[0]->text]);
        self::assertEquals((object) ['weight' => '5'], $answers[0]->raw->choice_metadata);
    }

    /**
     * @param list<string> $texts
     */
    #[DataProvider('readableAnswers')]
    public function testReadsTheAnswersWithTheQuestions(int $questionId, ?string $heading, array $texts): void
    {
        $answered = $this->answered()[$questionId] ?? self::fail("Question {$questionId} is not answered");

        self::assertSame($heading, $answered->question?->heading);
        self::assertSame($texts, $answered->texts());
    }

    /**
     * @return iterable<string, array{int, string|null, list<string>}>
     */
    public static function readableAnswers(): iterable
    {
        yield 'single choice with other' => [101, 'Which monkey would you rather have as a pet?', ['Mandrill', 'Other (please specify): A gorilla']];
        yield 'multiple choice' => [102, 'Which monkeys would you like as pets?', ['Capuchin', 'Baboon']];
        yield 'open ended' => [103, "What's your favorite thing about monkeys?", ['They are funny']];
        yield 'matrix' => [201, "What is each of your family members' favorite ice cream?", ['Mother: Chocolate', 'Father: Vanilla']];
        yield 'matrix menu' => [202, 'Which texture and taste do you prefer on your ice cream?', ['Chocolate: Texture: Chunky', 'Cookies and Cream: Flavor: Light']];
        yield 'several texts' => [203, 'What are your favorite flavors?', ['Your favorite: Vanilla', 'Second favorite: Mint']];
        yield 'not in the survey any more' => [999, null, ['', 'From a deleted question']];
    }

    public function testKeepsTheOrderOfTheResponse(): void
    {
        $answered = $this->answered();

        self::assertSame([101, 102, 103, 201, 202, 203, 999], array_keys($answered));
        self::assertNull(($answered[999] ?? null)?->question);
    }

    public function testAnswersOfOneQuestionOnTwoPagesAreTogether(): void
    {
        $question = ['id' => 101, 'answers' => [['choice_id' => 1011]]];
        $this->answer('survey_details');
        $survey = $this->surveyMonkey->survey(1001)->details();
        $answered = $this->response(['pages' => [['id' => 11, 'questions' => [$question]], ['id' => 12, 'questions' => [$question]]]])->withQuestions($survey);

        self::assertSame(['Capuchin', 'Capuchin'], ($answered[101] ?? null)?->texts());
    }

    public function testAnOptionThatIsNotInTheQuestionAnyMoreIsLeftOut(): void
    {
        $this->answer('survey_details');
        $survey = $this->surveyMonkey->survey(1001)->details();
        $answered = $this->response(['pages' => [['id' => 12, 'questions' => [['id' => 201, 'answers' => [['row_id' => 2011, 'choice_id' => 1]]]]]]])->withQuestions($survey);

        self::assertSame(['Mother'], ($answered[201] ?? null)?->texts());
    }

    public function testNeedsTheDetailsOfTheSurvey(): void
    {
        $this->answer('survey');
        $survey = $this->surveyMonkey->survey(1001)->get();
        $response = $this->response();

        $this->expectException(DetailsNotLoadedException::class);
        $response->withQuestions($survey);
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function response(array $changes = []): Response
    {
        $this->answer('response', $changes);

        return $this->surveyMonkey->survey(1001)->response(9001)->get();
    }

    /**
     * @return array<int, AnsweredQuestion>
     */
    private function answered(): array
    {
        $this->answer('survey_details');
        $survey = $this->surveyMonkey->survey(1001)->details();

        return $this->response()->withQuestions($survey);
    }

    public function testAColonAtTheEndOfALabelIsNotRepeated(): void
    {
        $question = new Question(new Json((object) ['id' => '1', 'answers' => (object) ['rows' => [(object) ['id' => '2', 'text' => 'Your favorite:']]]]));
        $answered = new AnsweredQuestion($question, [new Answer(new Json((object) ['row_id' => '2', 'text' => 'Vanilla']), 1)]);

        self::assertSame(['Your favorite: Vanilla'], $answered->texts());
    }

    public function testStarsAreReadAsTheirWeight(): void
    {
        $question = new Question(new Json((object) ['id' => '1', 'answers' => (object) [
            'rows' => [(object) ['id' => '2', 'text' => '']],
            'choices' => [(object) ['id' => '3', 'text' => '', 'weight' => 4]],
        ]]));
        $answered = new AnsweredQuestion($question, [new Answer(new Json((object) ['row_id' => '2', 'choice_id' => '3']), 1)]);

        self::assertSame(['4'], $answered->texts());
    }
}
