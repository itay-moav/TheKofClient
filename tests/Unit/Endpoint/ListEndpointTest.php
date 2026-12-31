<?php

declare(strict_types=1);

namespace TheKof\Tests\Unit\Endpoint;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use TheKof\Exception\InvalidArgumentException;
use TheKof\Exception\InvalidResponseException;
use TheKof\Exception\ServerException;
use TheKof\Model\Collector;
use TheKof\Model\Response;
use TheKof\Model\ResponseStatus;
use TheKof\Model\Survey;
use TheKof\SortOrder;
use TheKof\Tests\Fixtures\ApiTestCase;

final class ListEndpointTest extends ApiTestCase
{
    /**
     * @param array<int|string>|bool|\DateTimeInterface|int|string|\BackedEnum $value
     */
    #[DataProvider('filterValues')]
    public function testSendsAFilterAsSurveyMonkeyWantsIt(array|bool|\DateTimeInterface|int|string|\BackedEnum $value, string $expected): void
    {
        self::assertSame(
            'GET ' . self::API . "/surveys?x={$expected}",
            self::describe($this->surveyMonkey->surveys()->filter('x', $value)->request()),
        );
    }

    /**
     * @return iterable<string, array{array<int|string>|bool|\DateTimeInterface|int|string|\BackedEnum, string}>
     */
    public static function filterValues(): iterable
    {
        yield 'text' => ['a b&c=d+é', 'a%20b%26c%3Dd%2B%C3%A9'];
        yield 'empty text' => ['', ''];
        yield 'number' => [42, '42'];
        yield 'zero' => [0, '0'];
        yield 'true' => [true, 'true'];
        yield 'false' => [false, 'false'];
        yield 'list' => [['response_count', 'date_created'], 'response_count%2Cdate_created'];
        yield 'list of ids' => [[1, '2', 3], '1%2C2%2C3'];
        yield 'empty list' => [[], ''];
        yield 'enum' => [ResponseStatus::Completed, 'completed'];
        yield 'date in UTC' => [new \DateTimeImmutable('2026-03-01 10:00:00 UTC'), '2026-03-01T10%3A00%3A00'];
        yield 'date in another zone' => [new \DateTimeImmutable('2026-03-01 22:30:00 -05:00'), '2026-03-02T03%3A30%3A00'];
        yield 'date that can change' => [new \DateTime('2026-07-01 02:00:00', new \DateTimeZone('Europe/Paris')), '2026-07-01T00%3A00%3A00'];
    }

    public function testDoesNotChangeTheDateOfTheCaller(): void
    {
        $date = new \DateTime('2026-07-01 02:00:00', new \DateTimeZone('Europe/Paris'));
        self::assertStringContainsString('2026-07-01T00%3A00%3A00', $this->surveyMonkey->surveys()->filter('start_modified_at', $date)->request()->url);

        self::assertSame('2026-07-01T02:00:00+02:00', $date->format(DATE_ATOM));
    }

    public function testSorts(): void
    {
        $surveys = $this->surveyMonkey->surveys();

        self::assertSame('GET ' . self::API . '/surveys?sort_by=title&sort_order=ASC', self::describe($surveys->sortBy('title')->request()));
        self::assertSame(
            'GET ' . self::API . '/surveys?sort_by=date_modified&sort_order=DESC',
            self::describe($surveys->sortBy('title')->sortBy('date_modified', SortOrder::Descending)->request()),
        );
    }

    public function testAListIsNeverChangedByWhatIsMadeFromIt(): void
    {
        $surveys = $this->surveyMonkey->surveys();
        $english = $surveys->filter('title', 'pets');
        $sorted = $english->sortBy('title');
        $other = $english->filter('title', 'cars');
        $linked = $english->fromLink(self::API . '/surveys?page=4');

        self::assertSame(self::API . '/surveys', $surveys->request()->url);
        self::assertSame(self::API . '/surveys?title=pets&page=3', $english->request(3)->url);
        self::assertSame(self::API . '/surveys?title=pets', $english->request()->url);
        self::assertSame(self::API . '/surveys?title=pets&sort_by=title&sort_order=ASC', $sorted->request()->url);
        self::assertSame(self::API . '/surveys?title=cars', $other->request()->url);
        self::assertSame(self::API . '/surveys?page=4', $linked->request()->url);
    }

    #[TestWith([0, null])]
    #[TestWith([-1, 10])]
    #[TestWith([null, 0])]
    #[TestWith([1, -10])]
    public function testRejectsAPageBelowOne(?int $page, ?int $perPage): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('page and perPage start at 1'));
        $this->surveyMonkey->surveys()->request($page, $perPage);
    }

    public function testContinuesFromALink(): void
    {
        $this->answer('surveys_page_2');
        $this->answer('surveys_page_1');

        $page = $this->surveyMonkey->surveys()->fromLink(self::API . '/surveys?page=2&per_page=2&title=a%20b')->get();
        self::assertSame(2, $page->number);
        $page->previous();

        $this->assertSent(
            'GET ' . self::API . '/surveys?page=2&per_page=2&title=a%20b',
            'GET ' . self::API . '/surveys?page=1&per_page=2&title=a%20b',
        );
    }

    public function testNeverSendsTheTokenToTheHostOfALink(): void
    {
        self::assertSame(
            self::API . '/surveys?page=2',
            $this->surveyMonkey->surveys()->fromLink('https://evil.example/v3/surveys?page=2')->request()->url,
        );
    }

    public function testRejectsALinkToAnotherList(): void
    {
        $link = self::API . '/surveys/1001/collectors?page=2';

        $this->expectExceptionObject(new InvalidArgumentException("[{$link}] is not a link to /surveys"));
        // Assigned because of #[\NoDiscard].
        $list = $this->surveyMonkey->surveys()->fromLink($link);
        self::fail($list->request()->url);
    }

    public function testEveryListHasItsOwnModel(): void
    {
        $this->answer('surveys_page_1');
        $this->answer('collectors');
        $this->answer('responses');
        $survey = $this->surveyMonkey->survey(1001);

        self::assertContainsOnlyInstancesOf(Survey::class, $this->surveyMonkey->surveys()->get()->items);
        self::assertContainsOnlyInstancesOf(Collector::class, $survey->collectors()->get()->items);
        self::assertContainsOnlyInstancesOf(Response::class, $survey->responses()->get()->items);
    }

    public function testCreateReturnsTheNewItem(): void
    {
        $this->answer('survey');

        self::assertSame(1001, $this->surveyMonkey->surveys()->create('Customer feedback')->id);
    }

    public function testFirstAsksForOneItem(): void
    {
        $this->answer('surveys_page_1');

        self::assertSame(1001, $this->surveyMonkey->surveys()->filter('title', 'x')->first()?->id);
        $this->assertSent('GET ' . self::API . '/surveys?title=x&page=1&per_page=1');
    }

    public function testFirstOfAnEmptyListIsNull(): void
    {
        $this->http->json(['data' => [], 'total' => 0]);

        self::assertNull($this->surveyMonkey->surveys()->first());
    }

    public function testEachGoesOverAllPagesAndKeepsTheFilters(): void
    {
        $this->answer('surveys_page_1');
        $this->answer('surveys_page_2');

        $ids = [];
        foreach ($this->surveyMonkey->surveys()->filter('title', 'x')->sortBy('title')->each(2) as $index => $survey) {
            $ids[$index] = $survey->id;
        }

        self::assertSame([1001, 1002, 1003], $ids);
        $this->assertSent(
            'GET ' . self::API . '/surveys?title=x&sort_by=title&sort_order=ASC&per_page=2',
            'GET ' . self::API . '/surveys?title=x&sort_by=title&sort_order=ASC&page=2&per_page=2',
        );
    }

    public function testEachLoadsAPageOnlyWhenItIsNeeded(): void
    {
        $this->answer('surveys_page_1');
        $surveys = $this->surveyMonkey->surveys()->each();
        $this->assertSent();

        self::assertSame(1001, $surveys->current()->id);
        $surveys->next();
        self::assertSame(1002, $surveys->current()->id);

        $this->assertSent('GET ' . self::API . '/surveys');
    }

    public function testEachOfAnEmptyListIsEmpty(): void
    {
        $this->http->json(['data' => [], 'total' => 0, 'links' => []]);

        self::assertSame([], iterator_to_array($this->surveyMonkey->surveys()->each()));
        $this->assertSent('GET ' . self::API . '/surveys');
    }

    public function testEachStopsAtAnEmptyPageAlsoIfItHasANextLink(): void
    {
        $this->answer('surveys_page_1');
        $this->answer('surveys_page_1', ['data' => [], 'page' => 2]);

        self::assertCount(2, iterator_to_array($this->surveyMonkey->surveys()->each()));
        self::assertCount(2, $this->http->sent);
    }

    public function testEachPassesAnErrorOnAfterTheItemsThatWorked(): void
    {
        $this->answer('surveys_page_1');
        // The first attempt and two retries.
        $this->http->json([], 500)->json([], 500)->json([], 500);

        $surveys = $this->surveyMonkey->surveys()->each();
        self::assertSame(1001, $surveys->current()->id);
        $surveys->next();
        self::assertSame(1002, $surveys->current()->id);

        $this->expectException(ServerException::class);
        $surveys->next();
    }

    public function testAPageWithoutANumberTakesItFromTheLink(): void
    {
        $this->http->json(['data' => []]);

        self::assertSame(3, $this->surveyMonkey->surveys()->fromLink('/v3/surveys?page=3')->get()->number);
    }

    public function testEachStopsIfTheServerRepeatsAPage(): void
    {
        $page = ['data' => [['id' => '1']], 'page' => 1, 'links' => ['next' => 'https://api.surveymonkey.com/v3/surveys?page=2']];
        $this->http->json($page)->json($page);

        self::assertCount(1, iterator_to_array($this->surveyMonkey->surveys()->each()));
        self::assertCount(2, $this->http->sent);
    }

    public function testAnAnswerWithoutAListIsAnError(): void
    {
        $this->http->json(['status' => 1, 'errmsg' => 'Client revoked access grant']);

        $this->expectException(InvalidResponseException::class);

        $this->surveyMonkey->surveys()->get();
    }
}
