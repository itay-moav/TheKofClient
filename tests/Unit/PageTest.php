<?php

declare(strict_types=1);

namespace TheKof\Tests\Unit;

use TheKof\Model\Survey;
use TheKof\Tests\Fixtures\ApiTestCase;

final class PageTest extends ApiTestCase
{
    public function testHasTheNumbersAndLinksOfTheList(): void
    {
        $this->answer('surveys_page_1');
        $page = $this->surveyMonkey->surveys()->get();

        self::assertSame(3, $page->total);
        self::assertSame(1, $page->number);
        self::assertSame(2, $page->perPage);
        self::assertSame(self::API . '/surveys?page=2&per_page=2', $page->nextLink);
        self::assertNull($page->previousLink);
    }

    public function testIsCountedAndLoopedByItsOwnItems(): void
    {
        $this->answer('surveys_page_1');
        $page = $this->surveyMonkey->surveys()->get();

        self::assertCount(2, $page);
        self::assertSame($page->items, iterator_to_array($page));
        self::assertSame([1001, 1002], array_map(static fn(Survey $survey): int => $survey->id, $page->items));
        self::assertSame($page->items[0] ?? null, $page->first());
    }

    public function testGoesForthAndBackWithTheSameFilters(): void
    {
        $this->answer('surveys_page_1');
        $this->answer('surveys_page_2');
        $this->answer('surveys_page_1');

        $first = $this->surveyMonkey->surveys()->filter('title', 'x')->get(perPage: 2);
        $second = $first->next();
        self::assertSame(2, $second?->number);
        self::assertSame(1003, $second->first()?->id);
        self::assertSame(1, $second->previous()?->number);

        $this->assertSent(
            'GET ' . self::API . '/surveys?title=x&per_page=2',
            'GET ' . self::API . '/surveys?title=x&page=2&per_page=2',
            'GET ' . self::API . '/surveys?title=x&page=1&per_page=2',
        );
    }

    public function testThereIsNothingBeforeTheFirstAndAfterTheLastPage(): void
    {
        $this->answer('surveys_page_1');
        $this->answer('surveys_page_2');
        $first = $this->surveyMonkey->surveys()->get();
        $last = $this->surveyMonkey->surveys()->get(2);

        self::assertNull($first->previous());
        self::assertNull($last->next());
        self::assertCount(2, $this->http->sent);
    }

    public function testAPreviousLinkOnTheFirstPageIsIgnored(): void
    {
        $this->answer('surveys_page_1', ['links' => ['prev' => self::API . '/surveys?page=0']]);

        self::assertNull($this->surveyMonkey->surveys()->get()->previous());
    }

    public function testAnEmptyPage(): void
    {
        $this->http->json(['data' => [], 'per_page' => 50, 'page' => 1, 'total' => 0, 'links' => ['self' => self::API . '/surveys']]);
        $page = $this->surveyMonkey->surveys()->get();

        self::assertCount(0, $page);
        self::assertSame([], iterator_to_array($page));
        self::assertNull($page->first());
        self::assertNull($page->next());
        self::assertSame(0, $page->total);
    }

    public function testMissingNumbersComeFromTheCall(): void
    {
        $this->http->json(['data' => [['id' => 1]]])->json(['data' => [['id' => 1]]]);

        $asked = $this->surveyMonkey->surveys()->get(3, 10);
        self::assertSame([1, 3, 10], [$asked->total, $asked->number, $asked->perPage]);

        $default = $this->surveyMonkey->surveys()->get();
        self::assertSame([1, 1, 1], [$default->total, $default->number, $default->perPage]);
    }

    public function testWrongTypesDoNotBreakIt(): void
    {
        $this->http->json(['data' => [null, 'x', ['id' => '7']], 'page' => 'two', 'per_page' => [], 'total' => '30', 'links' => ['next' => 5]]);
        $page = $this->surveyMonkey->surveys()->get();

        self::assertSame(7, $page->first()?->id);
        self::assertSame([1, 30, 1], [count($page), $page->total, $page->number]);
        self::assertNull($page->next());
    }
}
