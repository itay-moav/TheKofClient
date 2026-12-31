<?php

declare(strict_types=1);

namespace TheKof\Tests\Unit\Endpoint;

use PHPUnit\Framework\Attributes\DataProvider;
use TheKof\Http\ApiRequest;
use TheKof\Model\CollectorType;
use TheKof\Model\Model;
use TheKof\Model\NewCollector;
use TheKof\Page;
use TheKof\SurveyMonkey;
use TheKof\Tests\Fixtures\ApiTestCase;

/**
 * Every call sends exactly what its request method shows.
 */
final class RequestsTest extends ApiTestCase
{
    /**
     * @param \Closure(SurveyMonkey): ApiRequest          $preview
     * @param \Closure(SurveyMonkey): (Model|Page<Model>) $call
     */
    #[DataProvider('calls')]
    public function testTheCallSendsWhatItsPreviewShows(string $expected, string $fixture, \Closure $preview, \Closure $call): void
    {
        self::assertSame($expected, self::describe($preview($this->surveyMonkey)));
        $this->assertSent();

        $this->answer($fixture);
        $call($this->surveyMonkey);

        $this->assertSent($expected);
    }

    /**
     * @return iterable<string, array{string, string, \Closure(SurveyMonkey): ApiRequest, \Closure(SurveyMonkey): (Model|Page<Model>)}>
     */
    public static function calls(): iterable
    {
        yield 'list surveys' => [
            'GET ' . self::API . '/surveys',
            'surveys_page_1',
            static fn(SurveyMonkey $s): ApiRequest => $s->surveys()->request(),
            static fn(SurveyMonkey $s): Page => $s->surveys()->get(),
        ];
        yield 'one page of the surveys' => [
            'GET ' . self::API . '/surveys?page=2&per_page=2',
            'surveys_page_2',
            static fn(SurveyMonkey $s): ApiRequest => $s->surveys()->request(2, 2),
            static fn(SurveyMonkey $s): Page => $s->surveys()->get(2, 2),
        ];
        yield 'create a survey' => [
            'POST ' . self::API . '/surveys {"title":"Été / 2026","nickname":"Q1","custom_variables":{"region":"Region"}}',
            'survey',
            static fn(SurveyMonkey $s): ApiRequest => $s->surveys()->createRequest('Été / 2026', ['nickname' => 'Q1', 'custom_variables' => ['region' => 'Region']]),
            static fn(SurveyMonkey $s): Model => $s->surveys()->create('Été / 2026', ['nickname' => 'Q1', 'custom_variables' => ['region' => 'Region']]),
        ];
        yield 'get a survey' => [
            'GET ' . self::API . '/surveys/1001',
            'survey',
            static fn(SurveyMonkey $s): ApiRequest => $s->survey(1001)->request(),
            static fn(SurveyMonkey $s): Model => $s->survey(1001)->get(),
        ];
        yield 'get a survey with its questions' => [
            'GET ' . self::API . '/surveys/1001/details',
            'survey_details',
            static fn(SurveyMonkey $s): ApiRequest => $s->survey(1001)->detailsRequest(),
            static fn(SurveyMonkey $s): Model => $s->survey(1001)->details(),
        ];
        yield 'update a survey' => [
            'PATCH ' . self::API . '/surveys/1001 {"title":"New title"}',
            'survey',
            static fn(SurveyMonkey $s): ApiRequest => $s->survey(1001)->updateRequest(['title' => 'New title']),
            static fn(SurveyMonkey $s): Model => $s->survey(1001)->update(['title' => 'New title']),
        ];
        yield 'list the collectors of a survey' => [
            'GET ' . self::API . '/surveys/1001/collectors',
            'collectors',
            static fn(SurveyMonkey $s): ApiRequest => $s->survey(1001)->collectors()->request(),
            static fn(SurveyMonkey $s): Page => $s->survey(1001)->collectors()->get(),
        ];
        yield 'create a collector' => [
            'POST ' . self::API . '/surveys/1001/collectors {"type":"email","name":"Newsletter"}',
            'collector',
            static fn(SurveyMonkey $s): ApiRequest => $s->survey(1001)->collectors()->createRequest(new NewCollector('Newsletter', CollectorType::Email)),
            static fn(SurveyMonkey $s): Model => $s->survey(1001)->collectors()->create(new NewCollector('Newsletter', CollectorType::Email)),
        ];
        yield 'get a collector' => [
            'GET ' . self::API . '/collectors/3001',
            'collector',
            static fn(SurveyMonkey $s): ApiRequest => $s->collector(3001)->request(),
            static fn(SurveyMonkey $s): Model => $s->collector(3001)->get(),
        ];
        yield 'update a collector' => [
            'PATCH ' . self::API . '/collectors/3001 {"status":"closed"}',
            'collector',
            static fn(SurveyMonkey $s): ApiRequest => $s->collector(3001)->updateRequest(['status' => 'closed']),
            static fn(SurveyMonkey $s): Model => $s->collector(3001)->update(['status' => 'closed']),
        ];
        yield 'list the responses of a survey' => [
            'GET ' . self::API . '/surveys/1001/responses/bulk',
            'responses',
            static fn(SurveyMonkey $s): ApiRequest => $s->survey(1001)->responses()->request(),
            static fn(SurveyMonkey $s): Page => $s->survey(1001)->responses()->get(),
        ];
        yield 'list the responses of a collector' => [
            'GET ' . self::API . '/collectors/3001/responses/bulk',
            'responses',
            static fn(SurveyMonkey $s): ApiRequest => $s->collector(3001)->responses()->request(),
            static fn(SurveyMonkey $s): Page => $s->collector(3001)->responses()->get(),
        ];
        yield 'get a response' => [
            'GET ' . self::API . '/surveys/1001/responses/9001/details',
            'response',
            static fn(SurveyMonkey $s): ApiRequest => $s->survey(1001)->response(9001)->request(),
            static fn(SurveyMonkey $s): Model => $s->survey(1001)->response(9001)->get(),
        ];
    }

    public function testCreateLeavesTheFiltersOfTheListOut(): void
    {
        self::assertSame(
            'POST ' . self::API . '/surveys {"title":"New"}',
            self::describe($this->surveyMonkey->surveys()->filter('title', 'Old')->createRequest('New')),
        );
        self::assertSame(
            'POST ' . self::API . '/surveys/1001/collectors {"type":"weblink","name":"New"}',
            self::describe($this->surveyMonkey->survey(1001)->collectors()->filter('name', 'Old')->createRequest(new NewCollector('New'))),
        );
    }

    public function testTheTitleArgumentWinsOverTheFields(): void
    {
        self::assertSame(
            'POST ' . self::API . '/surveys {"title":"Argument","language":"en"}',
            self::describe($this->surveyMonkey->surveys()->createRequest('Argument', ['title' => 'Field', 'language' => 'en'])),
        );
    }

    public function testEmptyCustomVariablesAreSentAsAnObject(): void
    {
        self::assertSame(
            'POST ' . self::API . '/surveys {"title":"New","custom_variables":{}}',
            self::describe($this->surveyMonkey->surveys()->createRequest('New', ['custom_variables' => []])),
        );
        self::assertSame(
            'PATCH ' . self::API . '/surveys/1001 {"custom_variables":{}}',
            self::describe($this->surveyMonkey->survey(1001)->updateRequest(['custom_variables' => []])),
        );
    }

    public function testCustomVariablesWithNumbersAsNamesAreSentAsAnObject(): void
    {
        self::assertSame(
            'PATCH ' . self::API . '/surveys/1001 {"custom_variables":{"0":"zero","1":"one"}}',
            self::describe($this->surveyMonkey->survey(1001)->updateRequest(['custom_variables' => ['zero', 'one']])),
        );
    }

    public function testOldCustomVariablesCanBeSentBackWithANewOne(): void
    {
        $this->answer('survey');
        $survey = $this->surveyMonkey->survey(1001)->get();

        self::assertSame(
            'PATCH ' . self::API . '/surveys/1001 {"custom_variables":{"new":"x","region":"Region of the customer","7":"Seven"}}',
            self::describe($this->surveyMonkey->survey(1001)->updateRequest(['custom_variables' => ['new' => 'x'] + ($survey->customVariables ?? [])])),
        );
    }
}
