<?php

declare(strict_types=1);

namespace TheKof\Tests\Unit\Model;

use TheKof\Exception\DetailsNotLoadedException;
use TheKof\Model\Survey;
use TheKof\Tests\Fixtures\ApiTestCase;

final class SurveyTest extends ApiTestCase
{
    public function testHasTheFieldsOfAFullSurvey(): void
    {
        $this->answer('survey');
        $survey = $this->surveyMonkey->survey(1001)->get();

        self::assertSame(1001, $survey->id);
        self::assertSame('Customer feedback', $survey->title);
        self::assertSame('Q1', $survey->nickname);
        self::assertSame('en', $survey->language);
        self::assertSame(6, $survey->questionCount);
        self::assertSame(2, $survey->pageCount);
        self::assertSame(12, $survey->responseCount);
        self::assertSame('2026-01-05T14:18:00+00:00', $survey->createdAt?->format(DATE_ATOM));
        self::assertSame('2026-02-06T09:30:00+00:00', $survey->modifiedAt?->format(DATE_ATOM));
        self::assertSame('https://www.surveymonkey.com/r/Preview/?sm=EXAMPLE', $survey->previewUrl);
        self::assertSame('https://www.surveymonkey.com/create/?sm=EXAMPLE', $survey->editUrl);
        self::assertSame('https://www.surveymonkey.com/collect/list?sm=EXAMPLE', $survey->collectUrl);
        self::assertSame('https://www.surveymonkey.com/analyze/EXAMPLE', $survey->analyzeUrl);
        self::assertSame(['region' => 'Region of the customer', 7 => 'Seven'], $survey->customVariables);
        self::assertNull($survey->pages);
        self::assertSame('5001', $survey->raw->owner);
    }

    public function testASurveyFromAListHasOnlyTheBasics(): void
    {
        $survey = $this->listed();

        self::assertSame([1001, 'Customer feedback', 'Q1'], [$survey->id, $survey->title, $survey->nickname]);
        self::assertNull($survey->language);
        self::assertNull($survey->questionCount);
        self::assertNull($survey->pageCount);
        self::assertNull($survey->responseCount);
        self::assertNull($survey->createdAt);
        self::assertNull($survey->modifiedAt);
        self::assertNull($survey->previewUrl);
        self::assertNull($survey->editUrl);
        self::assertNull($survey->collectUrl);
        self::assertNull($survey->analyzeUrl);
        self::assertNull($survey->customVariables);
        self::assertNull($survey->pages);
    }

    public function testWrongTypesDoNotBreakIt(): void
    {
        $this->http->json([
            'id' => 5,
            'title' => null,
            'nickname' => 7,
            'language' => ['en'],
            'question_count' => 'many',
            'page_count' => 1.5,
            'response_count' => '12',
            'date_created' => 'not a date',
            'date_modified' => '',
            'preview' => false,
            'custom_variables' => ['a' => 1, 'b' => true, 'c' => null, 'd' => ['x']],
            'pages' => 'none',
        ]);
        $survey = $this->surveyMonkey->survey(5)->get();

        self::assertSame(['', ''], [$survey->title, $survey->nickname]);
        self::assertNull($survey->language);
        self::assertNull($survey->questionCount);
        self::assertNull($survey->pageCount);
        self::assertSame(12, $survey->responseCount);
        self::assertNull($survey->createdAt);
        self::assertNull($survey->modifiedAt);
        self::assertNull($survey->previewUrl);
        self::assertSame(['a' => '1', 'b' => '1', 'c' => '', 'd' => ''], $survey->customVariables);
        self::assertSame([], $survey->pages);
    }

    public function testLoadGetsTheRestOfAListedSurvey(): void
    {
        $listed = $this->listed();
        $this->answer('survey');
        $loaded = $listed->load();

        self::assertSame('en', $loaded->language);
        self::assertNull($listed->language);
        $this->assertSent('GET ' . self::API . '/surveys', 'GET ' . self::API . '/surveys/1001');
    }

    public function testLoadSendsNothingIfTheSurveyIsFull(): void
    {
        $this->answer('survey');
        $this->answer('survey_details');
        $survey = $this->surveyMonkey->survey(1001)->get();
        // Its custom variables are empty, which is not the same as missing.
        $details = $this->surveyMonkey->survey(1001)->details();

        self::assertSame($survey, $survey->load());
        self::assertSame($details, $details->load());
        self::assertCount(2, $this->http->sent);
    }

    public function testDetailsGetsThePagesOnce(): void
    {
        $listed = $this->listed();
        $this->answer('survey_details');
        $details = $listed->details();

        self::assertCount(2, $details->pages ?? []);
        self::assertSame($details, $details->details());
        $this->assertSent('GET ' . self::API . '/surveys', 'GET ' . self::API . '/surveys/1001/details');
    }

    public function testQuestionsAreThoseOfAllPagesById(): void
    {
        $this->answer('survey_details');
        $questions = $this->surveyMonkey->survey(1001)->details()->questions();

        self::assertSame([101, 102, 103, 201, 202, 203], array_keys($questions));
        self::assertSame('matrix', ($questions[202] ?? null)?->family);
    }

    public function testEverySurveyHasItsOwnQuestions(): void
    {
        $this->answer('survey_details');
        $this->http->json(['id' => 2, 'pages' => [['id' => 1, 'questions' => [['id' => 55]]]]]);
        $first = $this->surveyMonkey->survey(1001)->details();
        $second = $this->surveyMonkey->survey(2)->details();

        self::assertCount(6, $first->questions());
        self::assertSame([55], array_keys($second->questions()));
    }

    public function testQuestionsNeedTheDetails(): void
    {
        $survey = $this->listed();

        $this->expectExceptionObject(new DetailsNotLoadedException('Call details() before you ask survey 1001 for its questions'));
        $survey->questions();
    }

    public function testUpdateReturnsANewSurvey(): void
    {
        $listed = $this->listed();
        $this->answer('survey', ['title' => 'New title']);

        self::assertSame('New title', $listed->update(['title' => 'New title', 'custom_variables' => []])->title);
        self::assertSame('Customer feedback', $listed->title);
        $this->assertSent('GET ' . self::API . '/surveys', 'PATCH ' . self::API . '/surveys/1001 {"title":"New title","custom_variables":{}}');
    }

    public function testLeadsToItsCollectorsAndResponses(): void
    {
        $survey = $this->listed();

        self::assertSame(self::API . '/surveys/1001/collectors', $survey->collectors()->request()->url);
        self::assertSame(self::API . '/surveys/1001/responses/bulk', $survey->responses()->request()->url);
    }

    private function listed(): Survey
    {
        $this->answer('surveys_page_1');

        return $this->surveyMonkey->surveys()->get()->first() ?? self::fail('The list is empty');
    }
}
