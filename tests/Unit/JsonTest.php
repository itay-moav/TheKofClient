<?php

declare(strict_types=1);

namespace TheKof\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TheKof\Exception\InvalidResponseException;
use TheKof\Json;

#[CoversClass(Json::class)]
#[CoversClass(InvalidResponseException::class)]
final class JsonTest extends TestCase
{
    #[DataProvider('integers')]
    public function testInt(string $json, ?int $expected): void
    {
        self::assertSame($expected, self::value($json)->int('value'));
    }

    /**
     * @return iterable<string, array{string, int|null}>
     */
    public static function integers(): iterable
    {
        yield 'a number' => ['12', 12];
        yield 'a string' => ['"12"', 12];
        yield 'zero' => ['0', 0];
        yield 'negative' => ['"-3"', -3];
        yield 'a float' => ['1.5', null];
        yield 'too big' => ['"99999999999999999999"', null];
        yield 'text' => ['"12a"', null];
        yield 'an empty string' => ['""', null];
        yield 'a boolean' => ['true', null];
        yield 'null' => ['null', null];
        yield 'a list' => ['[12]', null];
    }

    #[DataProvider('dates')]
    public function testDate(string $json, ?string $expected): void
    {
        self::assertSame($expected, self::value($json)->date('value')?->format(\DateTimeInterface::ATOM));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function dates(): iterable
    {
        yield 'without a zone it is UTC' => ['"2026-03-01T10:20:30"', '2026-03-01T10:20:30+00:00'];
        yield 'with a zone' => ['"2026-03-01T10:20:30-05:00"', '2026-03-01T10:20:30-05:00'];
        yield 'an empty string is not now' => ['""', null];
        yield 'not a date' => ['"someday"', null];
        yield 'a number' => ['1772360430', null];
        yield 'null' => ['null', null];
    }

    public function testString(): void
    {
        self::assertSame('a', self::value('"a"')->string('value'));
        self::assertSame('', self::value('""')->string('value'));
        self::assertNull(self::value('1')->string('value'));
    }

    public function testBool(): void
    {
        self::assertTrue(self::value('true')->bool('value'));
        self::assertFalse(self::value('false')->bool('value'));
        self::assertNull(self::value('1')->bool('value'));
        self::assertNull(self::value('"true"')->bool('value'));
    }

    public function testObject(): void
    {
        self::assertSame('b', self::value('{"a":"b"}')->object('value')?->string('a'));
        self::assertNull(self::value('[]')->object('value'));
        self::assertNull(self::value('"a"')->object('value'));
    }

    public function testObjectsSkipsWhatIsNotAnObject(): void
    {
        $objects = self::value('[{"id":"1"}, null, 5, [], {"id":"2"}]')->objects('value');

        self::assertSame([1, 2], array_map(static fn(Json $json): int => $json->id(), $objects));
    }

    public function testObjectsOfSomethingElseIsEmpty(): void
    {
        self::assertSame([], self::value('{"id":"1"}')->objects('value'));
        self::assertSame([], self::value('null')->objects('value'));
    }

    public function testStrings(): void
    {
        self::assertSame(
            ['a' => 'x', 5 => '7', 'c' => '1', 'd' => '', 'e' => ''],
            self::value('{"a":"x", "5":7, "c":true, "d":null, "e":["y"]}')->strings('value'),
        );
        self::assertSame([], self::value('{}')->strings('value'));
        self::assertSame([], self::value('[]')->strings('value'));
        self::assertNull(self::value('["x"]')->strings('value'));
        self::assertNull(self::value('"x"')->strings('value'));
    }

    public function testADateIsNotRelative(): void
    {
        self::assertNull(self::value('"tomorrow"')->date('value'));
        self::assertNull(self::value('"2026-13-45"')->date('value'));
    }

    public function testAMissingFieldIsNull(): void
    {
        $json = new Json(new \stdClass());

        self::assertNull($json->int('value'));
        self::assertNull($json->string('value'));
        self::assertNull($json->bool('value'));
        self::assertNull($json->date('value'));
        self::assertNull($json->object('value'));
        self::assertNull($json->strings('value'));
        self::assertSame([], $json->objects('value'));
    }

    public function testId(): void
    {
        self::assertSame(12, new Json((object) ['id' => '12'])->id());
        self::assertSame(13, self::value('13')->id('value'));
    }

    public function testNoId(): void
    {
        $this->expectException(InvalidResponseException::class);
        $this->expectExceptionMessageIsOrContains('SurveyMonkey sent an answer without a valid [id]');

        new Json((object) ['id' => 'abc'])->id();
    }

    private static function value(string $json): Json
    {
        return new Json((object) ['value' => json_decode($json, flags: JSON_THROW_ON_ERROR)]);
    }
}
