<?php

declare(strict_types=1);

namespace TheKof\Tests\Unit\Model;

use TheKof\Model\Collector;
use TheKof\Model\CollectorStatus;
use TheKof\Model\CollectorType;
use TheKof\Model\RedirectType;
use TheKof\Tests\Fixtures\ApiTestCase;

final class CollectorTest extends ApiTestCase
{
    public function testHasTheFieldsOfAFullCollector(): void
    {
        $this->answer('collector');
        $collector = $this->surveyMonkey->collector(3001)->get();

        self::assertSame(3001, $collector->id);
        self::assertSame('Web link', $collector->name);
        self::assertSame(CollectorType::WebLink, $collector->type);
        self::assertSame(CollectorStatus::Open, $collector->status);
        self::assertSame(1001, $collector->surveyId);
        self::assertSame(12, $collector->responseCount);
        self::assertSame('https://www.surveymonkey.com/r/EXAMPLE', $collector->url);
        self::assertSame('https://www.example.com/thanks', $collector->redirectUrl);
        self::assertSame(RedirectType::Url, $collector->redirectType);
        self::assertFalse($collector->allowMultipleResponses);
        self::assertSame('2026-01-06T07:56:55-05:00', $collector->createdAt?->format(DATE_ATOM));
        self::assertSame('2026-02-06T12:56:55+00:00', $collector->modifiedAt?->format(DATE_ATOM));
        self::assertSame(100, $collector->raw->response_limit);
    }

    public function testACollectorFromAListHasOnlyTheBasics(): void
    {
        $collector = $this->listed();

        self::assertSame([3001, 'Web link'], [$collector->id, $collector->name]);
        self::assertNull($collector->type);
        self::assertNull($collector->status);
        self::assertNull($collector->surveyId);
        self::assertNull($collector->responseCount);
        self::assertNull($collector->url);
        self::assertNull($collector->redirectUrl);
        self::assertNull($collector->redirectType);
        self::assertNull($collector->allowMultipleResponses);
        self::assertNull($collector->createdAt);
        self::assertNull($collector->modifiedAt);
    }

    public function testUnknownAndWrongValuesDoNotBreakIt(): void
    {
        $this->http->json([
            'id' => 3001,
            'name' => null,
            'type' => 'hologram',
            'status' => 'paused',
            'redirect_type' => null,
            'url' => null,
            'allow_multiple_responses' => 'yes',
            'date_created' => 1767225600,
        ]);
        $collector = $this->surveyMonkey->collector(3001)->get();

        self::assertSame('', $collector->name);
        self::assertNull($collector->type);
        self::assertSame('hologram', $collector->raw->type);
        self::assertNull($collector->status);
        self::assertNull($collector->redirectType);
        self::assertNull($collector->url);
        self::assertNull($collector->allowMultipleResponses);
        self::assertNull($collector->createdAt);
    }

    public function testLoadGetsTheRestOnlyIfItIsMissing(): void
    {
        $listed = $this->listed();
        $this->answer('collector', ['redirect_type' => null]);
        $loaded = $listed->load();

        self::assertSame('https://www.surveymonkey.com/r/EXAMPLE', $loaded->url);
        self::assertNull($listed->url);
        self::assertSame($loaded, $loaded->load());
        $this->assertSent('GET ' . self::API . '/surveys/1001/collectors', 'GET ' . self::API . '/collectors/3001');
    }

    public function testUpdateReturnsANewCollector(): void
    {
        $this->answer('collector');
        $this->answer('collector', ['status' => 'closed']);
        $collector = $this->surveyMonkey->collector(3001)->get();
        $closed = $collector->update(['status' => CollectorStatus::Closed]);

        self::assertSame(CollectorStatus::Closed, $closed->status);
        self::assertSame(CollectorStatus::Open, $collector->status);
        $this->assertSent('GET ' . self::API . '/collectors/3001', 'PATCH ' . self::API . '/collectors/3001 {"status":"closed"}');
    }

    public function testLeadsToItsResponses(): void
    {
        self::assertSame(self::API . '/collectors/3001/responses/bulk', $this->listed()->responses()->request()->url);
    }

    private function listed(): Collector
    {
        $this->answer('collectors');

        return $this->surveyMonkey->survey(1001)->collectors()->get()->first() ?? self::fail('The list is empty');
    }
}
