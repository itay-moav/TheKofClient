<?php

declare(strict_types=1);

namespace TheKof\Tests\Unit\Endpoint;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use TheKof\Exception\InvalidArgumentException;
use TheKof\Exception\InvalidResponseException;
use TheKof\Exception\NotFoundException;
use TheKof\SurveyMonkey;
use TheKof\Tests\Fixtures\ApiTestCase;

final class ItemEndpointTest extends ApiTestCase
{
    #[TestWith([0])]
    #[TestWith([-5])]
    public function testRejectsAnIdThatIsNotPositive(int $id): void
    {
        $calls = [
            fn(): object => $this->surveyMonkey->survey($id),
            fn(): object => $this->surveyMonkey->collector($id),
            fn(): object => $this->surveyMonkey->survey(1001)->response($id),
        ];
        $messages = [];
        foreach ($calls as $call) {
            try {
                $call();
            } catch (InvalidArgumentException $e) {
                $messages[] = $e->getMessage();
            }
        }

        self::assertSame(array_fill(0, 3, "[{$id}] is not an id"), $messages);
    }

    public function testKnowsItsId(): void
    {
        self::assertSame(1001, $this->surveyMonkey->survey(1001)->id);
        self::assertSame(3001, $this->surveyMonkey->collector(3001)->id);
        self::assertSame(9001, $this->surveyMonkey->survey(1001)->response(9001)->id);
    }

    /**
     * @param \Closure(SurveyMonkey): object $update
     */
    #[DataProvider('emptyUpdates')]
    public function testAnUpdateWithoutChangesIsNotSent(\Closure $update, string $path): void
    {
        try {
            $update($this->surveyMonkey);
            self::fail('It was accepted');
        } catch (InvalidArgumentException $e) {
            self::assertSame("There is nothing to change in {$path}", $e->getMessage());
        }
        $this->assertSent();
    }

    /**
     * @return iterable<string, array{\Closure(SurveyMonkey): object, string}>
     */
    public static function emptyUpdates(): iterable
    {
        yield 'survey' => [static fn(SurveyMonkey $s): object => $s->survey(1001)->update([]), '/surveys/1001'];
        yield 'collector' => [static fn(SurveyMonkey $s): object => $s->collector(3001)->update([]), '/collectors/3001'];
    }

    public function testAMissingItemIsAnException(): void
    {
        $this->http->json(['error' => ['id' => '1020', 'name' => 'Resource Not Found', 'message' => 'No survey', 'http_status_code' => 404]], 404);

        $this->expectException(NotFoundException::class);
        $this->surveyMonkey->survey(1001)->get();
    }

    public function testAnItemWithoutAnIdIsAnException(): void
    {
        $this->http->json(['title' => 'No id']);

        $this->expectExceptionObject(new InvalidResponseException('SurveyMonkey sent an answer without a valid [id]'));
        $this->surveyMonkey->survey(1001)->get();
    }
}
